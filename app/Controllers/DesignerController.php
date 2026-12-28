<?php
namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\CardDesignService;
use App\Services\LoyaltyService;
use App\Services\OnboardingService;
use App\Services\PdfService;
use App\Services\QrService;

/**
 * Card designer + QR styles/stand graphic (build 20261213c).
 * Design lives in businesses.card_* columns; QR presentation in qr_*.
 */
class DesignerController
{
    private function biz(): array { return Middleware::requireOwner(); }

    /** Stamps-required validation shared by designer/program/admin: 2-50. */
    public static function validStampsRequired($value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value)) return null;
        $n = (int)$value;
        return ($n >= 2 && $n <= 50 && (string)$n === trim((string)$value)) ? $n : null;
    }

    // ---------- Card designer ----------
    public function designer(): void
    {
        $biz = $this->biz();
        View::render('dashboard/designer', [
            'title' => 'Card designer',
            'business' => $biz,
            'program' => LoyaltyService::program((int)$biz['id']),
            'design' => CardDesignService::design($biz),
            'templates' => CardDesignService::TEMPLATES,
            'reviewEnabled' => !isset($biz['review_enabled']) || !empty($biz['review_enabled']),
            'icons' => array_keys(CardDesignService::ICONS),
        ], 'layouts/app');
    }

    public function designerSave(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        Middleware::guardWritable((int)$biz['id']);
        $design = CardDesignService::design($biz);
        $data = [
            'card_template' => CardDesignService::validTemplate((string)input('card_template')),
            'card_bg_color' => CardDesignService::validColor((string)input('card_bg_color'), $design['bg']),
            'card_stamp_color' => CardDesignService::validColor((string)input('card_stamp_color'), $design['stamp']),
            'card_reward_color' => CardDesignService::validColor((string)input('card_reward_color'), $design['reward']),
            'card_text_color' => CardDesignService::validColor((string)input('card_text_color'), $design['text']),
            'card_stamp_icon' => CardDesignService::validIcon((string)input('card_stamp_icon'), $design['stamp_icon']),
            'card_reward_icon' => CardDesignService::validIcon((string)input('card_reward_icon'), $design['reward_icon']),
            // Keep brand colours in sync so older screens match the card.
            'primary_color' => CardDesignService::validColor((string)input('card_bg_color'), $design['bg']),
            'secondary_color' => CardDesignService::validColor((string)input('card_stamp_color'), $design['stamp']),
        ];
        $logo = OnboardingController::handleLogoUpload();
        if ($logo) $data['logo_path'] = $logo;
        $header = OnboardingController::handleImageUpload('header_image', 'card_header');
        if ($header) $data['card_header_image'] = $header;
        if (input('remove_header')) $data['card_header_image'] = null;

        // Reward settings write through to the primary program.
        $stampsRequired = self::validStampsRequired(input('stamps_required'));
        if ($stampsRequired === null) {
            flash('danger', 'Stamps required must be a whole number between 2 and 50 (e.g. 5, 8, 10 or 12).');
            redirect('/dashboard/designer');
        }
        $program = LoyaltyService::program((int)$biz['id']);
        $programData = [
            'stamps_required' => $stampsRequired,
            'reward_description' => trim((string)input('reward_description')) ?: ($program['reward_description'] ?? 'Free item'),
            'milestone_push_enabled' => input('milestone_push_enabled') ? 1 : 0,
        ];
        try {
            DB::update('businesses', $data, 'id=?', [(int)$biz['id']]);
            // Google reviews toggle lives on the designer too; same
            // businesses.review_enabled switch as Feedback settings.
            try { DB::update('businesses', ['review_enabled' => input('review_enabled') ? 1 : 0], 'id=?', [(int)$biz['id']]); } catch (\Throwable $e) {}
            if ($program) {
                DB::update('loyalty_programs', $programData, 'id=? AND business_id=?', [(int)$program['id'], (int)$biz['id']]);
            } else {
                DB::insert('loyalty_programs', $programData + [
                    'business_id' => (int)$biz['id'], 'name' => 'Loyalty card', 'type' => 'stamp', 'is_active' => 1,
                ]);
            }
        } catch (\Throwable $e) {
            flash('danger', 'Could not save design — has migration 003 been applied? (' . $e->getMessage() . ')');
            redirect('/dashboard/designer');
        }
        AuditService::log('card_design.updated', (int)$biz['id'], 'business', (int)$biz['id'], [
            'template' => $data['card_template'], 'stamps_required' => $stampsRequired,
        ]);
        flash('success', 'Card design applied. Your wallet card, join page and poster now use it.');
        redirect('/dashboard/designer');
    }

    public function designerReset(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        Middleware::guardWritable((int)$biz['id']);
        $template = CardDesignService::validTemplate((string)input('card_template'));
        $preset = CardDesignService::TEMPLATES[$template];
        try {
            DB::update('businesses', [
                'card_template' => $template,
                'card_bg_color' => $preset['bg'],
                'card_stamp_color' => $preset['stamp'],
                'card_reward_color' => $preset['reward'],
                'card_text_color' => $preset['text'],
                'card_stamp_icon' => $preset['stamp_icon'],
                'card_reward_icon' => $preset['reward_icon'],
                'card_header_image' => null,
                'primary_color' => $preset['bg'],
                'secondary_color' => $preset['stamp'],
            ], 'id=?', [(int)$biz['id']]);
        } catch (\Throwable $e) {
            flash('danger', 'Could not reset design — has migration 003 been applied?');
            redirect('/dashboard/designer');
        }
        AuditService::log('card_design.reset', (int)$biz['id'], 'business', (int)$biz['id'], ['template' => $template]);
        flash('success', 'Design reset to the ' . $preset['label'] . ' template.');
        redirect('/dashboard/designer');
    }

    // ---------- QR styles + stand graphic ----------
    public function qr(): void
    {
        $biz = $this->biz();
        $settings = CardDesignService::qrSettings($biz);
        // Preview overrides from the query string (not saved until POST).
        if (input('style')) $settings['style'] = CardDesignService::validQrStyle((string)input('style'));
        $settings['style_def'] = CardDesignService::QR_STYLES[$settings['style']];
        if (input('color')) $settings['color'] = CardDesignService::validColor((string)input('color'), $settings['color']);
        if (input('bg')) $settings['bg'] = CardDesignService::validColor((string)input('bg'), $settings['bg']);
        if (isset($_GET['logo'])) $settings['center_logo'] = (bool)input('logo');
        if (input('module')) $settings['module_style'] = CardDesignService::validQrModuleStyle((string)input('module'));
        [$settings['color'], $settings['bg']] = CardDesignService::qrSafeColors($settings['color'], $settings['bg']);
        View::render('dashboard/qr', [
            'title' => 'QR code & stand',
            'business' => $biz,
            'program' => LoyaltyService::program((int)$biz['id']),
            'design' => CardDesignService::design($biz),
            'qr' => $settings,
            'styles' => CardDesignService::QR_STYLES,
            'moduleStyles' => CardDesignService::QR_MODULE_STYLES,
            'joinUrl' => app_url('join/' . $biz['slug']),
            'shortUrl' => app_url('j/' . $biz['slug']),
            'logoFile' => self::logoFile($biz),
        ], 'layouts/app');
    }

    public function qrSave(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        Middleware::guardWritable((int)$biz['id']);
        $current = CardDesignService::qrSettings($biz);
        $color = CardDesignService::validColor((string)input('qr_color'), $current['color']);
        $bg = CardDesignService::validColor((string)input('qr_bg_color'), $current['bg']);
        if (!CardDesignService::qrContrastOk($color, $bg)) {
            flash('danger', 'Those QR colors would not scan reliably: the code must be clearly darker than its background (at least 4:1 contrast). Pick a darker code colour or a lighter background — nothing was saved.');
            redirect('/dashboard/qr');
        }
        $data = [
            'qr_style' => CardDesignService::validQrStyle((string)input('qr_style')),
            'qr_color' => $color,
            'qr_bg_color' => $bg,
            'qr_center_logo' => input('qr_center_logo') ? 1 : 0,
        ];
        try {
            DB::update('businesses', $data + ['qr_module_style' => CardDesignService::validQrModuleStyle((string)input('qr_module_style'))], 'id=?', [(int)$biz['id']]);
        } catch (\Throwable $e) {
            // Pre-migration 020: save the rest, module shape defaults classic.
            try { DB::update('businesses', $data, 'id=?', [(int)$biz['id']]); }
            catch (\Throwable $e2) {
                flash('danger', 'Could not save QR style — has migration 003 been applied?');
                redirect('/dashboard/qr');
            }
        }
        AuditService::log('qr_style.updated', (int)$biz['id']);
        flash('success', 'QR style saved. Poster, table tent and stand graphic now use it.');
        redirect('/dashboard/qr');
    }

    /** Downloadable QR PNG, generated locally (no vendor, no fetch). */
    public function qrDownload(): void
    {
        $biz = $this->biz();
        $settings = CardDesignService::qrSettings($biz);
        if (input('style')) $settings['style'] = CardDesignService::validQrStyle((string)input('style'));
        if (input('color')) $settings['color'] = CardDesignService::validColor((string)input('color'), $settings['color']);
        if (input('bg')) $settings['bg'] = CardDesignService::validColor((string)input('bg'), $settings['bg']);
        $centerLogo = isset($_GET['logo']) ? (bool)input('logo') : $settings['center_logo'];
        if (input('module')) $settings['module_style'] = CardDesignService::validQrModuleStyle((string)input('module'));
        [$settings['color'], $settings['bg']] = CardDesignService::qrSafeColors($settings['color'], $settings['bg']);
        $png = QrService::pngBytes(
            app_url('j/' . $biz['slug']),
            900,
            $settings['color'],
            $settings['bg'],
            $centerLogo ? self::logoFile($biz) : null,
            $settings['module_style']
        );
        if ($png === null) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'QR generation unavailable (GD extension required).';
            return;
        }
        OnboardingService::markPosterDownloaded((int)$biz['id']);
        header('Content-Type: image/png');
        header('Content-Disposition: attachment; filename="qr-' . $biz['slug'] . '-' . $settings['style'] . '.png"');
        header('Content-Length: ' . strlen($png));
        echo $png;
    }

    /** QR-only PDF (one page, shop name + code + join link). */
    public function qrPdf(): void
    {
        $biz = $this->biz();
        $settings = CardDesignService::qrSettings($biz);
        if (input('module')) $settings['module_style'] = CardDesignService::validQrModuleStyle((string)input('module'));
        if (input('color')) $settings['color'] = CardDesignService::validColor((string)input('color'), $settings['color']);
        if (input('bg')) $settings['bg'] = CardDesignService::validColor((string)input('bg'), $settings['bg']);
        [$settings['color'], $settings['bg']] = CardDesignService::qrSafeColors($settings['color'], $settings['bg']);
        $centerLogo = isset($_GET['logo']) ? (bool)input('logo') : $settings['center_logo'];
        PdfService::downloadBytes(
            'qr-' . $biz['slug'] . '.pdf',
            PdfService::qrPdf($biz, app_url('j/' . $biz['slug']), $settings, $centerLogo ? self::logoFile($biz) : null)
        );
    }

    /** Printable A5 counter stand graphic (print CSS). */
    public function stand(): void
    {
        $biz = $this->biz();
        OnboardingService::markPosterDownloaded((int)$biz['id']);
        View::render('dashboard/stand', [
            'title' => 'QR stand graphic',
            'business' => $biz,
            'program' => LoyaltyService::program((int)$biz['id']),
            'design' => CardDesignService::design($biz),
            'qr' => CardDesignService::qrSettings($biz),
            'joinUrl' => app_url('j/' . $biz['slug']),
            'logoFile' => self::logoFile($biz),
        ], '');
    }

    public function standPdf(): void
    {
        $biz = $this->biz();
        OnboardingService::markPosterDownloaded((int)$biz['id']);
        PdfService::downloadBytes(
            'stand-' . $biz['slug'] . '.pdf',
            PdfService::standPdf($biz, LoyaltyService::program((int)$biz['id']), app_url('j/' . $biz['slug']))
        );
    }

    /** Short join link /j/{slug} -> /join/{slug} (keeps ?ref=). */
    public function shortJoin(array $params): void
    {
        $biz = DB::one("SELECT slug FROM businesses WHERE slug=? AND status='active'", [$params['slug']]);
        if (!$biz) { http_response_code(404); View::render('errors/404', ['title' => 'Business not found']); return; }
        $ref = !empty($_GET['ref']) ? '?ref=' . urlencode((string)$_GET['ref']) : '';
        header('Location: /join/' . $biz['slug'] . $ref, true, 302);
    }

    public static function logoFile(array $biz): ?string
    {
        if (empty($biz['logo_path'])) return null;
        $path = dirname(__DIR__, 2) . '/storage/uploads/' . basename($biz['logo_path']);
        return is_file($path) ? $path : null;
    }
}
