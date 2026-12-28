<?php
namespace App\Services;

use App\Core\Env;

/**
 * QR rendering. Uses endroid/qr-code when installed; otherwise falls back to
 * a QR image API URL (and the views also load a JS QR library client-side).
 */
class QrService
{
    /** Returns an <img> tag for the given payload. */
    public static function img(string $data, int $size = 220, string $alt = 'QR code'): string
    {
        if (class_exists('Endroid\\QrCode\\QrCode') && class_exists('Endroid\\QrCode\\Writer\\PngWriter')) {
            try {
                $qr = new \Endroid\QrCode\QrCode($data);
                if (method_exists($qr, 'setSize')) $qr->setSize($size);
                $writer = new \Endroid\QrCode\Writer\PngWriter();
                $result = $writer->write($qr);
                $uri = method_exists($result, 'getDataUri') ? $result->getDataUri() : 'data:image/png;base64,' . base64_encode($result->getString());
                return '<img src="' . e($uri) . '" width="' . $size . '" height="' . $size . '" alt="' . e($alt) . '" class="qr-img">';
            } catch (\Throwable $e) { /* fall through */ }
        }
        $url = 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&data=' . urlencode($data);
        // data-qr lets the bundled JS QR generator replace the remote image offline.
        return '<img src="' . e($url) . '" data-qr="' . e($data) . '" width="' . $size . '" height="' . $size . '" alt="' . e($alt) . '" class="qr-img" loading="lazy">';
    }

    /**
     * PNG bytes for a QR payload, generated locally (endroid when vendor/
     * is installed, otherwise the built-in QrEncoderService + GD — no
     * outbound fetch, works on shared hosting). Optional centre logo.
     */
    public static function pngBytes(string $data, int $size = 720, string $fg = '#111827', string $bg = '#ffffff', ?string $logoPath = null, string $moduleStyle = 'classic'): ?string
    {
        if ($moduleStyle === 'classic' && strtolower($fg) === '#111827' && strtolower($bg) === '#ffffff' && class_exists('Endroid\\QrCode\\QrCode') && class_exists('Endroid\\QrCode\\Writer\\PngWriter')) {
            try {
                $qr = new \Endroid\QrCode\QrCode($data);
                if (method_exists($qr, 'setSize')) $qr->setSize($size);
                if (method_exists($qr, 'setMargin')) $qr->setMargin(16);
                $result = (new \Endroid\QrCode\Writer\PngWriter())->write($qr);
                $png = $result->getString();
                if ($logoPath && is_file($logoPath) && function_exists('imagecreatefromstring')) {
                    $img = @imagecreatefromstring($png);
                    $logo = @imagecreatefromstring((string)file_get_contents($logoPath));
                    if ($img && $logo) {
                        $w = imagesx($img);
                        $plate = (int)round($w * 0.22);
                        $inner = (int)round($w * 0.17);
                        $white = imagecolorallocate($img, 255, 255, 255);
                        imagefilledrectangle($img, intdiv($w - $plate, 2), intdiv($w - $plate, 2),
                            intdiv($w - $plate, 2) + $plate - 1, intdiv($w - $plate, 2) + $plate - 1, $white);
                        imagecopyresampled($img, $logo, intdiv($w - $inner, 2), intdiv($w - $inner, 2), 0, 0,
                            $inner, $inner, imagesx($logo), imagesy($logo));
                        ob_start(); imagepng($img); $png = ob_get_clean();
                        imagedestroy($img); imagedestroy($logo);
                    }
                }
                return $png ?: null;
            } catch (\Throwable $e) { /* fall through to built-in encoder */ }
        }
        return QrEncoderService::png($data, $size, $fg, $bg, $logoPath, $moduleStyle);
    }

    /** Data URI (for use inside an existing <img src="...">) using locally generated PNG. */
    public static function dataUriStyled(string $data, int $size, string $fg, string $bg, ?string $logoPath, string $moduleStyle = 'classic'): string
    {
        $png = self::pngBytes($data, max(360, $size * 2), $fg, $bg, $logoPath, $moduleStyle);
        if ($png === null) return 'https://api.qrserver.com/v1/create-qr-code/?size=' . $size . 'x' . $size . '&data=' . urlencode($data);
        return 'data:image/png;base64,' . base64_encode($png);
    }

    /** Data-URI <img> using locally generated PNG (colours + centre logo). */
    public static function imgStyled(string $data, int $size, string $fg, string $bg, ?string $logoPath, string $alt = 'QR code', string $moduleStyle = 'classic'): string
    {
        return '<img src="' . self::dataUriStyled($data, $size, $fg, $bg, $logoPath, $moduleStyle) . '" width="' . $size
            . '" height="' . $size . '" alt="' . e($alt) . '" class="qr-img">';
    }

    public static function secret(): string
    {
        return (string)Env::get('APP_KEY', 'loyaltystamp-dev-key-change-me');
    }

    /** Signed, short-lived token embedded in customer / location QR codes. */
    public static function signedToken(array $payload, int $ttlSeconds = 60): string
    {
        $payload['exp'] = time() + $ttlSeconds;
        $body = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $body, self::secret(), true)), '+/', '-_'), '=');
        return $body . '.' . $sig;
    }

    /** Returns the payload or null when signature/expiry check fails. */
    public static function verifyToken(string $token, ?int $now = null): ?array
    {
        $parts = explode('.', trim($token));
        if (count($parts) !== 2) return null;
        [$body, $sig] = $parts;
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $body, self::secret(), true)), '+/', '-_'), '=');
        if (!hash_equals($expected, $sig)) return null;
        $json = base64_decode(strtr($body, '-_', '+/'));
        $payload = json_decode($json, true);
        if (!is_array($payload)) return null;
        if (isset($payload['exp']) && (int)$payload['exp'] < ($now ?? time())) return null;
        return $payload;
    }
}
