<?php
namespace App\Services;

/** Generates valid PDFs by hand (no library needed). */
class PdfService
{
    private static function escape($s): string
    {
        // PDF standard fonts are Latin-1; strip anything outside it.
        $s = preg_replace('/[^\x20-\x7E]/', '', (string)$s);
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    private static function build(string $content, array $mediaBox = [0, 0, 595, 842], ?string $jpeg = null): string
    {
        $objects = [];
        $objects[] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        $resources = '<< /Font << /F1 5 0 R /F2 6 0 R >>';
        if ($jpeg !== null) $resources .= ' /XObject << /Im1 7 0 R >>';
        $resources .= ' >>';
        $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [" . implode(' ', $mediaBox)
            . "] /Contents 4 0 R /Resources $resources >>";
        $objects[] = "<< /Length " . strlen($content) . " >>\nstream\n$content\nendstream";
        $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
        $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>";
        if ($jpeg !== null) {
            $size = @getimagesizefromstring($jpeg);
            $w = $size[0] ?? 300; $h = $size[1] ?? 300;
            $objects[] = "<< /Type /XObject /Subtype /Image /Width $w /Height $h "
                . "/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length "
                . strlen($jpeg) . " >>\nstream\n$jpeg\nendstream";
        }
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n$obj\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $off) $pdf .= str_pad((string)$off, 10, '0', STR_PAD_LEFT) . " 00000 n \n";
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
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
    private static function qrJpeg(string $data, int $size = 600, string $fg = '#111827', string $bg = '#ffffff', ?string $logoPath = null): ?string
    {
        $png = QrService::pngBytes($data, $size, $fg, $bg, $logoPath);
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
        $clean = preg_replace('/[^\x20-\x7E]/', '', $text);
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
        $jpeg = self::qrJpeg($joinUrl, 600, $qr['color'], $qr['bg'], $qr['center_logo'] ? $logoFile : null);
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
    public static function standPdf(array $business, ?array $program, string $joinUrl): string
    {
        $design = CardDesignService::design($business);
        $qr = CardDesignService::qrSettings($business);
        $logoFile = !empty($business['logo_path'])
            ? dirname(__DIR__, 2) . '/storage/uploads/' . basename($business['logo_path']) : null;
        $jpeg = self::qrJpeg($joinUrl, 600, $qr['color'], $qr['bg'], $qr['center_logo'] ? $logoFile : null);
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
        $c .= self::centered('[ Add to Apple Wallet ]   [ Add to Google Wallet ]', $qrY - 96, 12, 'F2', $w);
        $c .= self::centered($joinUrl, 42, 11, 'F1', $w);
        return self::build($c, [0, 0, $w, $h], $jpeg);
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
