<?php
namespace App\Services;

/**
 * Self-contained QR Code encoder (byte mode, error-correction level M,
 * versions 1-10) so QR PNG downloads work on shared hosting with no
 * vendor/ directory and no outbound HTTP fetch. Renders with GD.
 *
 * Implements ISO/IEC 18004 essentials: GF(256) Reed-Solomon, block
 * interleaving, function patterns, mask evaluation and format/version
 * BCH information.
 */
class QrEncoderService
{
    /** version => [ec codewords per block, [[blocks, data codewords per block], ...]] for EC level M */
    private const EC_TABLE_M = [
        1 => [10, [[1, 16]]],
        2 => [16, [[1, 28]]],
        3 => [26, [[1, 44]]],
        4 => [18, [[2, 32]]],
        5 => [24, [[2, 43]]],
        6 => [16, [[4, 27]]],
        7 => [18, [[4, 31]]],
        8 => [22, [[2, 38], [2, 39]]],
        9 => [22, [[3, 36], [2, 37]]],
        10 => [26, [[4, 43], [1, 44]]],
    ];

    private const ALIGNMENT = [
        1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30],
        6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    private const REMAINDER_BITS = [1 => 0, 2 => 7, 3 => 7, 4 => 7, 5 => 7, 6 => 7, 7 => 0, 8 => 0, 9 => 0, 10 => 0];

    /** Byte-mode capacity (EC M) per version. */
    public static function capacity(int $version): int
    {
        $data = 0;
        foreach (self::EC_TABLE_M[$version][1] as [$blocks, $per]) $data += $blocks * $per;
        $countBits = $version >= 10 ? 16 : 8;
        return intdiv($data * 8 - 4 - $countBits, 8);
    }

    public static function versionFor(string $data): ?int
    {
        $len = strlen($data);
        for ($v = 1; $v <= 10; $v++) {
            if ($len <= self::capacity($v)) return $v;
        }
        return null;
    }

    /**
     * Encode to a module matrix: rows of 0/1 ints, no quiet zone.
     * Returns null when the payload exceeds version-10-M capacity.
     */
    public static function matrix(string $data): ?array
    {
        $version = self::versionFor($data);
        if ($version === null) return null;
        $codewords = self::finalCodewords($data, $version);
        $size = $version * 4 + 17;

        $best = null;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $m = self::buildMatrix($codewords, $version, $size, $mask);
            $penalty = self::penalty($m, $size);
            if ($penalty < $bestPenalty) { $bestPenalty = $penalty; $best = $m; }
        }
        return $best;
    }

    /**
     * Render PNG bytes with GD. $logoPath (local file) is composited in the
     * centre on a white plate when $centerLogo is true.
     */
    public static function png(string $data, int $size = 720, string $fg = '#111827', string $bg = '#ffffff', ?string $logoPath = null, string $moduleStyle = 'classic'): ?string
    {
        if (!function_exists('imagecreatetruecolor')) return null;
        $matrix = self::matrix($data);
        if ($matrix === null) return null;
        $modules = count($matrix);
        $quiet = 4;
        $total = $modules + $quiet * 2;
        $scale = max(1, intdiv($size, $total));
        $px = $scale * $total;
        $img = imagecreatetruecolor($px, $px);
        [$br, $bgc, $bb] = self::hexRgb($bg);
        [$fr, $fgc, $fb] = self::hexRgb($fg);
        $bgCol = imagecolorallocate($img, $br, $bgc, $bb);
        $fgCol = imagecolorallocate($img, $fr, $fgc, $fb);
        imagefill($img, 0, 0, $bgCol);
        for ($y = 0; $y < $modules; $y++) {
            for ($x = 0; $x < $modules; $x++) {
                if ($matrix[$y][$x]) {
                    self::drawModule($img, ($x + $quiet) * $scale, ($y + $quiet) * $scale, $scale, $fgCol, $moduleStyle, $x, $y, $modules);
                }
            }
        }
        if ($logoPath && is_file($logoPath)) {
            $logo = @imagecreatefromstring((string)file_get_contents($logoPath));
            if ($logo) {
                $plate = (int)round($px * 0.22);
                $inner = (int)round($px * 0.17);
                $px0 = intdiv($px - $plate, 2);
                $white = imagecolorallocate($img, 255, 255, 255);
                imagefilledrectangle($img, $px0, $px0, $px0 + $plate - 1, $px0 + $plate - 1, $white);
                $ix = intdiv($px - $inner, 2);
                imagecopyresampled($img, $logo, $ix, $ix, 0, 0, $inner, $inner, imagesx($logo), imagesy($logo));
                imagedestroy($logo);
            }
        }
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);
        return $png ?: null;
    }

    /**
     * One QR module in the chosen shape. Finder patterns (the three
     * corner squares) always stay solid squares — phone cameras locate
     * the code by them, so styling them is how pretty QRs stop scanning.
     */
    private static function drawModule($img, int $x0, int $y0, int $scale, int $col, string $style, int $mx, int $my, int $modules): void
    {
        $finder = ($mx < 8 && $my < 8) || ($mx >= $modules - 8 && $my < 8) || ($mx < 8 && $my >= $modules - 8);
        if ($finder || $style === 'classic' || $scale < 4) {
            imagefilledrectangle($img, $x0, $y0, $x0 + $scale - 1, $y0 + $scale - 1, $col);
            return;
        }
        $cx = $x0 + intdiv($scale, 2);
        $cy = $y0 + intdiv($scale, 2);
        switch ($style) {
            case 'dots':
                $d = max(2, (int)round($scale * 0.84));
                imagefilledellipse($img, $cx, $cy, $d, $d, $col);
                break;
            case 'boho':
                $d = max(2, (int)round($scale * 0.92));
                imagefilledellipse($img, $cx, $cy, $d, $d, $col);
                break;
            case 'rounded':
            case 'elegant':
                $inset = $style === 'elegant' ? max(1, (int)round($scale * 0.07)) : 0;
                $x1 = $x0 + $inset; $y1 = $y0 + $inset;
                $x2 = $x0 + $scale - 1 - $inset; $y2 = $y0 + $scale - 1 - $inset;
                $r = max(1, (int)round($scale * 0.32));
                imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $col);
                imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $col);
                foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$ex, $ey]) {
                    imagefilledellipse($img, $ex, $ey, $r * 2, $r * 2, $col);
                }
                break;
            case 'artistic':
                if (($mx + $my) % 2 === 0) {
                    $d = max(2, (int)round($scale * 0.9));
                    imagefilledellipse($img, $cx, $cy, $d, $d, $col);
                } else {
                    $inset = max(1, (int)round($scale * 0.06));
                    imagefilledrectangle($img, $x0 + $inset, $y0 + $inset, $x0 + $scale - 1 - $inset, $y0 + $scale - 1 - $inset, $col);
                }
                break;
            default:
                imagefilledrectangle($img, $x0, $y0, $x0 + $scale - 1, $y0 + $scale - 1, $col);
        }
    }

    private static function hexRgb(string $hex): array
    {
        if (!preg_match('/^#([0-9a-f]{6})$/i', $hex, $m)) return [17, 24, 39];
        $n = hexdec($m[1]);
        return [($n >> 16) & 255, ($n >> 8) & 255, $n & 255];
    }

    // ---------- data codewords + Reed-Solomon ----------

    private static function finalCodewords(string $data, int $version): array
    {
        [$ecPerBlock, $groups] = self::EC_TABLE_M[$version];
        $dataTotal = 0;
        foreach ($groups as [$blocks, $per]) $dataTotal += $blocks * $per;

        // Bitstream: mode 0100, count, bytes, terminator, byte align, pads.
        $bits = '';
        $append = function (int $value, int $length) use (&$bits) {
            for ($i = $length - 1; $i >= 0; $i--) $bits .= (($value >> $i) & 1) ? '1' : '0';
        };
        $append(0b0100, 4);
        $append(strlen($data), $version >= 10 ? 16 : 8);
        for ($i = 0; $i < strlen($data); $i++) $append(ord($data[$i]), 8);
        $capacityBits = $dataTotal * 8;
        $bits .= str_repeat('0', min(4, $capacityBits - strlen($bits)));
        while (strlen($bits) % 8 !== 0) $bits .= '0';
        $pads = ['11101100', '00010001'];
        for ($i = 0; strlen($bits) < $capacityBits; $i++) $bits .= $pads[$i % 2];

        $dataCodewords = [];
        for ($i = 0; $i < $dataTotal; $i++) $dataCodewords[] = bindec(substr($bits, $i * 8, 8));

        // Split into blocks, compute EC per block, interleave.
        $blocks = [];
        $offset = 0;
        foreach ($groups as [$count, $per]) {
            for ($b = 0; $b < $count; $b++) {
                $block = array_slice($dataCodewords, $offset, $per);
                $offset += $per;
                $blocks[] = [$block, self::reedSolomon($block, $ecPerBlock)];
            }
        }
        $result = [];
        $maxData = max(array_map(fn($b) => count($b[0]), $blocks));
        for ($i = 0; $i < $maxData; $i++) {
            foreach ($blocks as [$block]) if ($i < count($block)) $result[] = $block[$i];
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            foreach ($blocks as [, $ec]) $result[] = $ec[$i];
        }
        return $result;
    }

    private static function gfTables(): array
    {
        static $exp = null, $log = null;
        if ($exp === null) {
            $exp = array_fill(0, 512, 0);
            $log = array_fill(0, 256, 0);
            $x = 1;
            for ($i = 0; $i < 255; $i++) {
                $exp[$i] = $x;
                $log[$x] = $i;
                $x <<= 1;
                if ($x & 0x100) $x ^= 0x11d;
            }
            for ($i = 255; $i < 512; $i++) $exp[$i] = $exp[$i - 255];
        }
        return [$exp, $log];
    }

    private static function reedSolomon(array $data, int $ecLength): array
    {
        [$exp, $log] = self::gfTables();
        // Generator polynomial coefficients.
        $gen = [1];
        for ($i = 0; $i < $ecLength; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            foreach ($gen as $j => $coef) {
                $next[$j] ^= $coef;
                if ($coef !== 0) $next[$j + 1] ^= $exp[$log[$coef] + $i];
            }
            $gen = $next;
        }
        $rem = array_fill(0, $ecLength, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ $rem[0];
            array_shift($rem);
            $rem[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $ecLength; $i++) {
                    $coef = $gen[$i + 1];
                    if ($coef !== 0) $rem[$i] ^= $exp[$log[$coef] + $log[$factor]];
                }
            }
        }
        return $rem;
    }

    // ---------- matrix construction ----------

    private static function buildMatrix(array $codewords, int $version, int $size, int $mask): array
    {
        $m = array_fill(0, $size, array_fill(0, $size, null));

        $finder = function (int $x0, int $y0) use (&$m, $size) {
            for ($dy = -1; $dy <= 7; $dy++) {
                for ($dx = -1; $dx <= 7; $dx++) {
                    $x = $x0 + $dx; $y = $y0 + $dy;
                    if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) continue;
                    $inRing = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6
                        && ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6);
                    $inCore = $dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4;
                    $m[$y][$x] = ($inRing || $inCore) ? 1 : 0;
                }
            }
        };
        $finder(0, 0);
        $finder($size - 7, 0);
        $finder(0, $size - 7);

        // Timing patterns.
        for ($i = 8; $i < $size - 8; $i++) {
            $m[6][$i] = $i % 2 === 0 ? 1 : 0;
            $m[$i][6] = $i % 2 === 0 ? 1 : 0;
        }

        // Alignment patterns.
        $centers = self::ALIGNMENT[$version];
        foreach ($centers as $cy) {
            foreach ($centers as $cx) {
                // Skip only the three centres that overlap finder patterns;
                // centres on the timing lines still get an alignment pattern.
                if (($cx <= 8 && $cy <= 8) || ($cx >= $size - 9 && $cy <= 8) || ($cx <= 8 && $cy >= $size - 9)) continue;
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $m[$cy + $dy][$cx + $dx] = (max(abs($dx), abs($dy)) !== 1) ? 1 : 0;
                    }
                }
            }
        }

        // Reserve format information cells (filled after masking).
        for ($i = 0; $i < 9; $i++) {
            if ($m[8][$i] === null) $m[8][$i] = 0;
            if ($m[$i][8] === null) $m[$i][8] = 0;
        }
        for ($i = 0; $i < 8; $i++) {
            $m[8][$size - 1 - $i] = 0;
            $m[$size - 1 - $i][8] = 0;
        }
        $m[$size - 8][8] = 1; // dark module

        // Version information (versions >= 7).
        if ($version >= 7) {
            $bits = self::versionBits($version);
            for ($i = 0; $i < 18; $i++) {
                $bit = ($bits >> $i) & 1;
                $m[intdiv($i, 3)][$size - 11 + $i % 3] = $bit;
                $m[$size - 11 + $i % 3][intdiv($i, 3)] = $bit;
            }
        }

        // Data placement: zigzag from bottom-right, skipping column 6.
        $bitStream = '';
        foreach ($codewords as $cw) {
            for ($i = 7; $i >= 0; $i--) $bitStream .= (($cw >> $i) & 1) ? '1' : '0';
        }
        $bitStream .= str_repeat('0', self::REMAINDER_BITS[$version]);
        $idx = 0;
        $len = strlen($bitStream);
        $upward = true;
        for ($col = $size - 1; $col > 0; $col -= 2) {
            if ($col === 6) $col--;
            for ($rowStep = 0; $rowStep < $size; $rowStep++) {
                $row = $upward ? $size - 1 - $rowStep : $rowStep;
                foreach ([$col, $col - 1] as $x) {
                    if ($m[$row][$x] === null) {
                        $bit = $idx < $len ? (int)$bitStream[$idx] : 0;
                        $idx++;
                        if (self::maskApplies($mask, $row, $x)) $bit ^= 1;
                        $m[$row][$x] = $bit;
                    }
                }
            }
            $upward = !$upward;
        }

        // Format information (EC level M = 00), bit 14 (MSB) first.
        $format = self::formatBits($mask);
        $positions1 = [[0,8],[1,8],[2,8],[3,8],[4,8],[5,8],[7,8],[8,8],[8,7],[8,5],[8,4],[8,3],[8,2],[8,1],[8,0]];
        foreach ($positions1 as $i => [$x, $y]) $m[$y][$x] = ($format >> (14 - $i)) & 1;
        // Second copy: bits 7..0 along the top row (right side, MSB left),
        // bits 14..8 down the left column (bottom, MSB at the bottom).
        for ($i = 0; $i < 8; $i++) $m[8][$size - 8 + $i] = ($format >> (7 - $i)) & 1;
        for ($i = 0; $i < 7; $i++) $m[$size - 7 + $i][8] = ($format >> (8 + $i)) & 1;
        $m[$size - 8][8] = 1; // dark module

        return $m;
    }

    private static function maskApplies(int $mask, int $r, int $c): bool
    {
        return match ($mask) {
            0 => ($r + $c) % 2 === 0,
            1 => $r % 2 === 0,
            2 => $c % 3 === 0,
            3 => ($r + $c) % 3 === 0,
            4 => (intdiv($r, 2) + intdiv($c, 3)) % 2 === 0,
            5 => ($r * $c) % 2 + ($r * $c) % 3 === 0,
            6 => (($r * $c) % 2 + ($r * $c) % 3) % 2 === 0,
            7 => (($r + $c) % 2 + ($r * $c) % 3) % 2 === 0,
            default => false,
        };
    }

    private static function formatBits(int $mask): int
    {
        $data = (0b00 << 3) | $mask; // EC level M indicator = 00
        $d = $data << 10;
        $g = 0b10100110111;
        for ($i = 14; $i >= 10; $i--) {
            if (($d >> $i) & 1) $d ^= $g << ($i - 10);
        }
        return (($data << 10) | $d) ^ 0b101010000010010;
    }

    private static function versionBits(int $version): int
    {
        $d = $version << 12;
        $g = 0b1111100100101;
        for ($i = 17; $i >= 12; $i--) {
            if (($d >> $i) & 1) $d ^= $g << ($i - 12);
        }
        return ($version << 12) | $d;
    }

    /** Mask penalty score (simplified ISO evaluation rules 1-4). */
    private static function penalty(array $m, int $size): int
    {
        $score = 0;
        $lines = [];
        for ($y = 0; $y < $size; $y++) $lines[] = $m[$y];
        for ($x = 0; $x < $size; $x++) {
            $col = [];
            for ($y = 0; $y < $size; $y++) $col[] = $m[$y][$x];
            $lines[] = $col;
        }
        foreach ($lines as $line) {
            // Rule 1: runs of 5+.
            $run = 1;
            for ($i = 1; $i < $size; $i++) {
                if ($line[$i] === $line[$i - 1]) { $run++; }
                else { if ($run >= 5) $score += 3 + ($run - 5); $run = 1; }
            }
            if ($run >= 5) $score += 3 + ($run - 5);
            // Rule 3: finder-like patterns.
            $s = implode('', $line);
            $score += 40 * (substr_count($s, '10111010000') + substr_count($s, '00001011101'));
        }
        // Rule 2: 2x2 blocks.
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                if ($m[$y][$x] === $m[$y][$x + 1] && $m[$y][$x] === $m[$y + 1][$x] && $m[$y][$x] === $m[$y + 1][$x + 1]) $score += 3;
            }
        }
        // Rule 4: dark ratio.
        $dark = 0;
        foreach ($m as $row) $dark += array_sum($row);
        $ratio = $dark * 100 / ($size * $size);
        $score += (int)(abs($ratio - 50) / 5) * 10;
        return $score;
    }
}
