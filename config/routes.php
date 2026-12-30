<?php
use App\Core\Router;
use App\Controllers\AdminController;
use App\Controllers\ApiController;
use App\Controllers\AuthController;
use App\Controllers\BillingController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\HomeController;
use App\Controllers\OnboardingController;
use App\Controllers\StaffController;
use App\Controllers\GrowthController;
use App\Controllers\AdminGrowthController;
use App\Controllers\DesignerController;
use App\Controllers\MyStoresController;
use App\Controllers\McpController;
use App\Controllers\WinbackController;
use App\Controllers\ReviewController;
use App\Controllers\ReviewAdminController;
use App\Controllers\ReviewAlertsController;
use App\Controllers\ReviewMonitoringController;
use App\Controllers\ReviewStarterKitController;
use App\Controllers\ReviewKitController;
use App\Controllers\ReviewKitAdminController;
use App\Controllers\SiteAuditController;
use App\Controllers\ResellerController;
use App\Controllers\GapAnalysisController;

$router = new Router();

// Marketing
$router->get('/', [HomeController::class, 'home']);
$router->get('/features', [HomeController::class, 'features']);
$router->get('/pricing', [HomeController::class, 'pricing']);
$router->get('/referral-program', [HomeController::class, 'referralProgram']);
$router->get('/google-maps', [HomeController::class, 'googleMaps']);
$router->get('/google-reviews', [HomeController::class, 'googleReviews']); // REVIEWS plan (20261220e)
$router->get('/review-kits', [ReviewKitController::class, 'index']); // physical NFC/QR kits (20261220g)
$router->get('/site-audit', [HomeController::class, 'siteAudit']); // member Site Audit landing (20261227a)
$router->get('/faq', [HomeController::class, 'faq']);
$router->get('/about', [HomeController::class, 'about']); // agent-ready audit (20261228a)
$router->get('/llms.txt', [HomeController::class, 'llmsTxt']);
$router->get('/.well-known/mcp/server-card.json', [HomeController::class, 'mcpServerCard']);
$router->get('/contact', [HomeController::class, 'contact']);
$router->post('/contact', [HomeController::class, 'contactSubmit']);
// Reseller / partner program (20261229a)
$router->get('/reseller-program', [ResellerController::class, 'index']);
$router->get('/reseller-program/apply', [ResellerController::class, 'apply']);
$router->post('/reseller-program/apply', [ResellerController::class, 'applySubmit']);
$router->get('/terms', [HomeController::class, 'terms']);
$router->get('/privacy', [HomeController::class, 'privacy']);
$router->get('/sitemap.xml', [HomeController::class, 'sitemap']);
$router->get('/api-docs', [HomeController::class, 'apiDocs']);
$router->get('/mcp-docs', [HomeController::class, 'mcpDocs']);
$router->get('/compare', [HomeController::class, 'compareIndex']);
$router->get('/compare/{slug}', [HomeController::class, 'compare']);

// Auth
$router->get('/login', [AuthController::class, 'loginForm']);
$router->post('/login', [AuthController::class, 'login']);
$router->get('/login/2fa', [AuthController::class, 'twoFactorForm']);
$router->post('/login/2fa', [AuthController::class, 'twoFactorVerify']);
$router->post('/login/pin', [AuthController::class, 'staffPinLogin']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/signup', [AuthController::class, 'signupForm']);
$router->post('/signup', [AuthController::class, 'signup']);
$router->get('/forgot-password', [AuthController::class, 'forgotForm']);
$router->post('/forgot-password', [AuthController::class, 'forgot']);
$router->get('/reset-password', [AuthController::class, 'resetForm']);
$router->post('/reset-password', [AuthController::class, 'reset']);
$router->get('/customer/login', [AuthController::class, 'customerLoginForm']);
$router->post('/customer/login', [AuthController::class, 'sendOtp']);
$router->get('/customer/login/verify', [AuthController::class, 'verifyOtpForm']);
$router->post('/customer/login/verify', [AuthController::class, 'verifyOtp']);
$router->post('/customer/login/resend', [AuthController::class, 'sendOtp']);
$router->get('/customer/magic', [AuthController::class, 'magicLink']);

// Onboarding wizard
$router->get('/onboarding', [OnboardingController::class, 'index']);
$router->post('/onboarding/business', [OnboardingController::class, 'business']);
$router->post('/onboarding/location', [OnboardingController::class, 'location']);
$router->post('/onboarding/program', [OnboardingController::class, 'program']);
$router->post('/onboarding/review', [OnboardingController::class, 'review']); // REVIEWS setup (20261220e)
$router->post('/onboarding/plan', [OnboardingController::class, 'plan']);
$router->post('/onboarding/payment', [OnboardingController::class, 'payment']);

// My Stores multi-store switcher (build 20261213d)
$router->get('/my-stores', [MyStoresController::class, 'index']);
$router->post('/my-stores/create', [MyStoresController::class, 'create']);
$router->post('/my-stores/{id}/open', [MyStoresController::class, 'open']);

// Owner dashboard
$router->get('/dashboard', [DashboardController::class, 'index']);
$router->get('/dashboard/stats', [DashboardController::class, 'stats']);
$router->get('/dashboard/stats/export.csv', [DashboardController::class, 'exportStatsCsv']);
$router->get('/dashboard/customers/export.csv', [DashboardController::class, 'exportCustomersCsv']);
$router->get('/dashboard/locations', [DashboardController::class, 'locations']);
$router->post('/dashboard/locations', [DashboardController::class, 'locationSave']);
$router->post('/dashboard/locations/{id}/delete', [DashboardController::class, 'locationDelete']);
$router->get('/dashboard/staff', [DashboardController::class, 'staff']);
$router->post('/dashboard/staff', [DashboardController::class, 'staffSave']);
$router->post('/dashboard/staff/invite', [DashboardController::class, 'staffInvite']);
$router->post('/dashboard/staff/invite/{id}/resend', [DashboardController::class, 'staffInviteResend']);
$router->post('/dashboard/staff/invite/{id}/cancel', [DashboardController::class, 'staffInviteCancel']);
$router->get('/staff/invite/{token}', [AuthController::class, 'staffInviteForm']);
$router->post('/staff/invite/{token}', [AuthController::class, 'staffInviteAccept']);
$router->post('/dashboard/staff/{id}/delete', [DashboardController::class, 'staffDelete']);
$router->get('/dashboard/programs', [DashboardController::class, 'programs']);
$router->post('/dashboard/programs', [DashboardController::class, 'programSave']);
$router->post('/dashboard/programs/{id}/delete', [DashboardController::class, 'programDelete']);
$router->get('/dashboard/customers', [DashboardController::class, 'customers']);
$router->post('/dashboard/customers/{id}', [DashboardController::class, 'customerSave']);
$router->post('/dashboard/customers/{id}/adjust', [DashboardController::class, 'customerAdjust']);
$router->post('/dashboard/customers/{id}/notify', [DashboardController::class, 'customerNotify']);
$router->post('/dashboard/stamps/{id}/undo', [DashboardController::class, 'undoStamp']);
$router->get('/dashboard/rewards', [DashboardController::class, 'rewards']);
$router->post('/dashboard/rewards/{id}/redeem', [DashboardController::class, 'rewardRedeem']);
$router->get('/dashboard/campaigns', [DashboardController::class, 'campaigns']);
$router->post('/dashboard/campaigns', [DashboardController::class, 'campaignSave']);
$router->post('/dashboard/campaigns/{id}/send', [DashboardController::class, 'campaignSend']);
$router->get('/dashboard/branding', [DashboardController::class, 'branding']);
$router->post('/dashboard/branding', [DashboardController::class, 'brandingSave']);
$router->get('/dashboard/poster', [DashboardController::class, 'poster']);
$router->get('/dashboard/poster.pdf', [DashboardController::class, 'posterPdf']);
// Card designer / QR styles (build 20261213c)
$router->get('/dashboard/designer', [DesignerController::class, 'designer']);
$router->post('/dashboard/designer', [DesignerController::class, 'designerSave']);
$router->post('/dashboard/designer/reset', [DesignerController::class, 'designerReset']);
$router->get('/dashboard/qr', [DesignerController::class, 'qr']);
$router->post('/dashboard/qr', [DesignerController::class, 'qrSave']);
$router->get('/dashboard/qr/download.png', [DesignerController::class, 'qrDownload']);
$router->get('/dashboard/qr/download.pdf', [DesignerController::class, 'qrPdf']);
$router->get('/dashboard/qr/stand', [DesignerController::class, 'stand']);
$router->get('/dashboard/qr/stand.pdf', [DesignerController::class, 'standPdf']);
$router->get('/dashboard/api-keys', [DashboardController::class, 'apiKeys']);
$router->post('/dashboard/api-keys', [DashboardController::class, 'apiKeyCreate']);
$router->post('/dashboard/api-keys/{id}/revoke', [DashboardController::class, 'apiKeyRevoke']);
$router->post('/dashboard/webhooks', [DashboardController::class, 'webhookCreate']);
$router->post('/dashboard/webhooks/{id}/delete', [DashboardController::class, 'webhookDelete']);
$router->get('/dashboard/settings', [DashboardController::class, 'settings']);
$router->post('/dashboard/settings', [DashboardController::class, 'settingsSave']);
$router->post('/dashboard/settings/2fa/setup', [DashboardController::class, 'totpSetup']);
$router->post('/dashboard/settings/2fa/enable', [DashboardController::class, 'totpEnable']);
$router->post('/dashboard/settings/2fa/disable', [DashboardController::class, 'totpDisable']);
$router->get('/dashboard/support', [DashboardController::class, 'tickets']);
$router->post('/dashboard/support', [DashboardController::class, 'ticketCreate']);
$router->get('/dashboard/support/{id}', [DashboardController::class, 'ticketView']);
$router->post('/dashboard/support/{id}/reply', [DashboardController::class, 'ticketReply']);

// Billing
$router->get('/dashboard/billing', [BillingController::class, 'index']);
$router->post('/dashboard/billing/checkout', [BillingController::class, 'checkout']);
$router->get('/billing/paypal/return', [BillingController::class, 'paypalReturn']);
$router->get('/billing/paypal/cancelled', [BillingController::class, 'paypalCancelled']);
$router->post('/dashboard/billing/portal', [BillingController::class, 'portal']);
$router->post('/dashboard/billing/cancel', [BillingController::class, 'cancel']);
$router->get('/dashboard/billing/payment-method', [BillingController::class, 'paymentMethod']);
$router->post('/dashboard/billing/payment-method', [BillingController::class, 'paymentMethodSave']);
$router->get('/dashboard/billing/invoices/{id}/pdf', [BillingController::class, 'invoicePdf']);
$router->post('/webhooks/stripe', [BillingController::class, 'webhook']);
$router->post('/webhooks/paypal', [BillingController::class, 'paypalWebhook']);

// Staff app
$router->get('/staff', [StaffController::class, 'index']);
$router->get('/staff/location-qr', [StaffController::class, 'locationQr']);
$router->get('/staff/search', [StaffController::class, 'search']);
$router->get('/staff/cards', [StaffController::class, 'scanCards']);
$router->post('/staff/stamp', [StaffController::class, 'addStamp']);
$router->post('/staff/redeem', [StaffController::class, 'redeem']);
$router->post('/collect/confirm', [StaffController::class, 'confirmCollect']);

// Customer PWA
$router->get('/b/{slug}', [CustomerController::class, 'businessPage']);
$router->post('/b/{slug}/join', [CustomerController::class, 'join']);
$router->get('/wallet', [CustomerController::class, 'wallet']);
$router->get('/wallet/qr-token', [CustomerController::class, 'qrToken']);
$router->get('/collect', [CustomerController::class, 'collect']);
$router->post('/wallet/push-subscribe', [CustomerController::class, 'pushSubscribe']);
$router->post('/wallet/push-test', [CustomerController::class, 'pushTest']);
$router->post('/wallet/notifications-consent', [CustomerController::class, 'notificationsConsent']);
$router->get('/wallet/notifications.json', [CustomerController::class, 'notificationsJson']);
$router->get('/wallet/nearby', [CustomerController::class, 'nearby']);
$router->get('/unsubscribe/{token}', [CustomerController::class, 'unsubscribe']);
$router->post('/unsubscribe/{token}', [CustomerController::class, 'unsubscribe']); // List-Unsubscribe one-click
$router->get('/wallet/export', [CustomerController::class, 'exportData']);
$router->post('/wallet/delete', [CustomerController::class, 'deleteData']);
$router->get('/wallet/pass/{platform}/{id}', [CustomerController::class, 'walletPass']);
$router->get('/campaign/open/{token}', [CustomerController::class, 'campaignOpen']);
$router->get('/campaign/click/{token}', [CustomerController::class, 'campaignClick']);

// Super admin
$router->get('/admin', [AdminController::class, 'index']);
$router->get('/admin/businesses', [AdminController::class, 'businesses']);
$router->get('/admin/reviews', [AdminController::class, 'reviews']); // REVIEWS tracking (20261220e)
$router->get('/admin/reviews.csv', [AdminController::class, 'reviewsCsv']);
$router->get('/admin/businesses/{id}', [AdminController::class, 'businessView']);
$router->post('/admin/businesses/{id}/suspend', [AdminController::class, 'businessSuspend']);
$router->post('/admin/businesses/{id}/site-audit-toggle', [AdminController::class, 'businessSiteAuditToggle']); // Super Admin Site Audit switch (20261227b)
$router->post('/admin/businesses/{id}/program', [AdminController::class, 'businessProgramSave']);
$router->post('/admin/businesses/{id}/extend-trial', [AdminController::class, 'extendTrial']);
$router->post('/admin/businesses/{id}/impersonate', [AdminController::class, 'impersonate']);
$router->post('/admin/stop-impersonate', [AdminController::class, 'stopImpersonate']);
$router->get('/admin/plans', [AdminController::class, 'plans']);
$router->post('/admin/plans/{id}', [AdminController::class, 'planSave']);
$router->get('/admin/coupons', [AdminController::class, 'coupons']);
$router->post('/admin/coupons', [AdminController::class, 'couponSave']);
$router->post('/admin/coupons/{id}/delete', [AdminController::class, 'couponDelete']);
$router->get('/admin/tickets', [AdminController::class, 'tickets']);
$router->get('/admin/tickets/{id}', [AdminController::class, 'ticketView']);
$router->post('/admin/tickets/{id}/reply', [AdminController::class, 'ticketReply']);
$router->get('/admin/announcements', [AdminController::class, 'announcements']);
$router->post('/admin/announcements', [AdminController::class, 'announcementSave']);
$router->post('/admin/announcements/{id}/delete', [AdminController::class, 'announcementDelete']);
$router->get('/admin/email-templates', [AdminController::class, 'emailTemplates']);
$router->post('/admin/email-templates/{id}', [AdminController::class, 'emailTemplateSave']);
$router->get('/admin/billing-config', [AdminController::class, 'billingConfig']);
$router->get('/admin/google-setup', [AdminController::class, 'googleSetup']); // Google & AI setup (20261229a)
$router->get('/admin/gap-analysis', [GapAnalysisController::class, 'index']); // Gap analysis dashboard (20261229e)
$router->get('/admin/resellers', [ResellerController::class, 'adminIndex']); // Reseller applications (20261229a)
$router->get('/admin/resellers/{id}', [ResellerController::class, 'adminView']);
$router->post('/admin/resellers/{id}', [ResellerController::class, 'adminUpdate']);
$router->get('/admin/settings', [AdminController::class, 'settings']);
$router->post('/admin/settings', [AdminController::class, 'settingsSave']);
$router->get('/admin/logs', [AdminController::class, 'logs']);
$router->get('/admin/contact-messages', [AdminController::class, 'contactMessages']);

// MCP server (Phase 1 read-only analytics, PREMIUM Bearer key)
$router->post('/mcp', [McpController::class, 'handle']);
$router->get('/mcp', [McpController::class, 'methodNotAllowed']);
$router->get('/mcp/health', [McpController::class, 'health']);

// REST API v1
$router->get('/api/v1/customers', [ApiController::class, 'customers']);
$router->post('/api/v1/customers', [ApiController::class, 'createCustomer']);
$router->get('/api/v1/customers/{id}', [ApiController::class, 'getCustomer']);
$router->post('/api/v1/stamps', [ApiController::class, 'addStamp']);
$router->get('/api/v1/rewards', [ApiController::class, 'rewards']);
$router->post('/api/v1/rewards/{id}/redeem', [ApiController::class, 'redeemReward']);
$router->get('/api/v1/programs', [ApiController::class, 'programs']);
$router->get('/api/v1/webhooks', [ApiController::class, 'webhooks']);
$router->post('/api/v1/webhooks', [ApiController::class, 'createWebhook']);
$router->post('/api/v1/webhooks/{id}/delete', [ApiController::class, 'deleteWebhook']);


// ---------- Growth features (build 20261213b) ----------
// Sales: ROI, niche pages, business referrals
$router->get('/pricing/roi.json', [HomeController::class, 'roi']);
$router->get('/for/{slug}', [HomeController::class, 'niche']);
// /r/{...} serves review-request tokens AND business referral codes (see GrowthController::shortLink)
$router->get('/r/{code}', [GrowthController::class, 'shortLink']);
// Owner growth pages
$router->get('/dashboard/upgrade', [GrowthController::class, 'upgrade']);
$router->post('/dashboard/upgrade/click', [GrowthController::class, 'upgradeClick']);
$router->get('/dashboard/referrals', [GrowthController::class, 'referrals']);
$router->get('/dashboard/checklist', [GrowthController::class, 'checklist']);
$router->post('/dashboard/checklist/dismiss', [GrowthController::class, 'checklistDismiss']);
$router->get('/dashboard/case-study', [GrowthController::class, 'caseStudy']);
$router->post('/dashboard/case-study', [GrowthController::class, 'caseStudySave']);
$router->get('/dashboard/automations', [GrowthController::class, 'automations']);
$router->post('/dashboard/automations/{id}', [GrowthController::class, 'automationSave']);
$router->get('/dashboard/tiers', [GrowthController::class, 'tiers']);
$router->post('/dashboard/tiers', [GrowthController::class, 'tiersSave']);
$router->get('/dashboard/feedback', [GrowthController::class, 'feedback']);
$router->post('/dashboard/feedback/settings', [GrowthController::class, 'reviewSettingsSave']);
$router->get('/dashboard/geofence', [GrowthController::class, 'geofence']);
$router->post('/dashboard/geofence', [GrowthController::class, 'geofenceSave']);
$router->get('/dashboard/retention', [GrowthController::class, 'retention']);
$router->get('/dashboard/retention/export.csv', [GrowthController::class, 'retentionCsv']);
// Customer retention: fast SMS join, feedback, geofence consent
$router->get('/join/{slug}', [GrowthController::class, 'fastJoin']);
$router->post('/join/{slug}/send', [GrowthController::class, 'fastJoinSend']);
$router->post('/join/{slug}/verify', [GrowthController::class, 'fastJoinVerify']);
$router->get('/join/{slug}/done', [GrowthController::class, 'joinDone']);
$router->get('/j/{slug}', [DesignerController::class, 'shortJoin']);
$router->get('/feedback/{token}', [GrowthController::class, 'feedbackForm']);
$router->post('/feedback/{token}', [GrowthController::class, 'feedbackSubmit']);
$router->post('/wallet/review-dismiss', [CustomerController::class, 'reviewDismiss']);
$router->post('/wallet/geofence-consent', [CustomerController::class, 'geofenceConsent']);
// Super admin growth tools
$router->get('/admin/niche-pages', [AdminGrowthController::class, 'nichePages']);
$router->post('/admin/niche-pages', [AdminGrowthController::class, 'nicheSave']);
$router->post('/admin/niche-pages/{id}/delete', [AdminGrowthController::class, 'nicheDelete']);
$router->get('/admin/crm', [AdminGrowthController::class, 'crm']);
$router->post('/admin/crm', [AdminGrowthController::class, 'crmCreate']);
$router->get('/admin/crm/{id}', [AdminGrowthController::class, 'crmView']);
$router->post('/admin/crm/{id}', [AdminGrowthController::class, 'crmUpdate']);
$router->post('/admin/crm/{id}/notes', [AdminGrowthController::class, 'crmNote']);
$router->post('/admin/crm/{id}/delete', [AdminGrowthController::class, 'crmDelete']);
$router->get('/admin/case-studies', [AdminGrowthController::class, 'caseStudies']);
$router->post('/admin/case-studies/{id}', [AdminGrowthController::class, 'caseStudyModerate']);
$router->get('/admin/prompt-funnel', [AdminGrowthController::class, 'promptFunnel']);
// Referral bonus tracking (build 20261213g)
$router->get('/admin/referrals', [AdminGrowthController::class, 'referrals']);
$router->post('/admin/referrals/{id}/adjust', [AdminGrowthController::class, 'referralAdjust']);
$router->post('/admin/referrals/{id}/revoke', [AdminGrowthController::class, 'referralRevoke']);
$router->post('/admin/referrals/{id}/apply', [AdminGrowthController::class, 'referralApply']);

// 30-day win-back sequence (build 20261213l, GROWTH+)
$router->get('/dashboard/automations/winback', [WinbackController::class, 'index']);
$router->post('/dashboard/automations/winback/settings', [WinbackController::class, 'settingsSave']);
$router->post('/dashboard/automations/winback/promo/redeem', [WinbackController::class, 'promoRedeemOwner']);
$router->get('/staff/promo', [WinbackController::class, 'staffPromo']);
$router->post('/staff/promo/redeem', [WinbackController::class, 'staffPromoRedeem']);
$router->post('/webhooks/sms/inbound', [WinbackController::class, 'smsInbound']);

// Google review Phases 2-4 (build 20261220b, migration 012): public review
// page behind counter QR/NFC/receipt links, owner materials + NFC/snapshots,
// feedback handling/export, and the review REST API. Public page takes an
// optional location id so per-location posters point at the right listing.
$router->get('/review/{slug}', [ReviewController::class, 'publicPage']);
$router->get('/review/{slug}/{location_id}', [ReviewController::class, 'publicPage']);
$router->post('/review/{slug}/feedback', [ReviewController::class, 'feedback']);
$router->get('/dashboard/review-materials', [ReviewController::class, 'materials']);
$router->get('/dashboard/review-poster', [ReviewController::class, 'poster']);
$router->get('/dashboard/review-poster.pdf', [ReviewController::class, 'posterPdf']);
// Digital starter kit (build 20261220f, migration 016): the 15-minute setup
// a REVIEWS shop lands on, plus the one-click PDF. Gated in the controller on
// review_alerts (REVIEWS/GROWTH/PREMIUM), so these aren't in PlanAccessService.
$router->get('/dashboard/starter-kit', [ReviewStarterKitController::class, 'index']);
$router->post('/dashboard/starter-kit/google-link', [ReviewStarterKitController::class, 'googleLink']);
$router->post('/dashboard/starter-kit/alerts', [ReviewStarterKitController::class, 'alerts']);
$router->post('/dashboard/starter-kit/step', [ReviewStarterKitController::class, 'step']);
$router->get('/dashboard/starter-kit.pdf', [ReviewStarterKitController::class, 'kitPdf']);
$router->get('/dashboard/review-counter-card.pdf', [ReviewStarterKitController::class, 'counterCardPdf']);
$router->get('/dashboard/feedback/export.csv', [GrowthController::class, 'feedbackExportCsv']);
$router->post('/dashboard/feedback/{id}/handled', [GrowthController::class, 'feedbackHandled']);
$router->get('/dashboard/review-nfc', [ReviewAdminController::class, 'reviewNfc']);
$router->post('/dashboard/review-nfc/snapshots', [ReviewAdminController::class, 'snapshotCreate']);
$router->post('/dashboard/review-nfc/snapshots/fetch', [ReviewAdminController::class, 'snapshotFetch']);
$router->post('/dashboard/review-nfc/snapshots/{id}/delete', [ReviewAdminController::class, 'snapshotDelete']);
// Interim review alerts (build 20261220c, GROWTH+): listing totals checked
// every few hours plus private feedback, in one inbox. Counts and average
// rating only until Google approves real Business Profile access.
$router->get('/dashboard/review-alerts', [ReviewAlertsController::class, 'index']);
$router->post('/dashboard/review-alerts/preferences', [ReviewAlertsController::class, 'preferencesSave']);
$router->post('/dashboard/review-alerts/{id}/snooze', [ReviewAlertsController::class, 'snooze']);
$router->post('/dashboard/review-alerts/{id}/handled', [ReviewAlertsController::class, 'handled']);
// Google review monitoring + AI drafts (build 20261220d, migration 014,
// GROWTH+): OAuth connect/callback, listing mapping and sync, the reviews
// inbox with owner-approved replies, and the Pub/Sub push endpoint. Until
// Google approves Business Profile access the pages say so and the interim
// alerts above stay the working version; the webhook fails closed.
$router->get('/dashboard/review-monitoring', [ReviewMonitoringController::class, 'index']);
$router->get('/dashboard/review-monitoring/connect', [ReviewMonitoringController::class, 'connect']);
$router->get('/oauth/google/callback', [ReviewMonitoringController::class, 'callback']);
$router->post('/dashboard/review-monitoring/discover', [ReviewMonitoringController::class, 'discover']);
$router->post('/dashboard/review-monitoring/map', [ReviewMonitoringController::class, 'mapLocation']);
$router->post('/dashboard/review-monitoring/sync', [ReviewMonitoringController::class, 'sync']);
$router->post('/dashboard/review-monitoring/disconnect', [ReviewMonitoringController::class, 'disconnect']);
$router->get('/dashboard/google-reviews', [ReviewMonitoringController::class, 'inbox']);
$router->post('/dashboard/google-reviews/ai-settings', [ReviewMonitoringController::class, 'aiSettingsSave']);
$router->post('/dashboard/google-reviews/{id}/draft', [ReviewMonitoringController::class, 'draft']);
$router->post('/dashboard/google-reviews/{id}/reply', [ReviewMonitoringController::class, 'reply']);
$router->post('/webhooks/google/pubsub', [ReviewMonitoringController::class, 'pubsub']);
$router->post('/api/v1/review-requests', [ApiController::class, 'createReviewRequest']);
$router->get('/api/v1/review-stats', [ApiController::class, 'reviewStats']);

// Physical review kits (build 20261220g, migration 017): order requests by
// default, because there's no supplier or stock yet. Card payment exists
// behind REVIEW_KITS_STRIPE_ENABLED (off) and the controller refuses before
// any Stripe call while it's off. Not in PlanAccessService: every plan has
// review_collection, and the controller checks owner + a real subscription.
$router->get('/dashboard/review-kits', [ReviewKitController::class, 'orderForm']);
$router->post('/dashboard/review-kits/order', [ReviewKitController::class, 'placeOrder']);
$router->get('/dashboard/review-kits/orders', [ReviewKitController::class, 'orders']);
$router->get('/dashboard/review-kits/orders/{id}', [ReviewKitController::class, 'orderDetail']);
$router->post('/dashboard/review-kits/orders/{id}/cancel', [ReviewKitController::class, 'cancel']);
$router->post('/dashboard/review-kits/orders/{id}/pay', [ReviewKitController::class, 'pay']);
$router->get('/admin/review-kits', [ReviewKitAdminController::class, 'index']);
$router->get('/admin/review-kits/{id}', [ReviewKitAdminController::class, 'detail']);
$router->get('/admin/review-kits/{id}/programming-sheet', [ReviewKitAdminController::class, 'programmingSheet']);
$router->post('/admin/review-kits/{id}/status', [ReviewKitAdminController::class, 'status']);
$router->post('/admin/review-kits/{id}/notes', [ReviewKitAdminController::class, 'notes']);
$router->get('/admin/review-kit-products', [ReviewKitAdminController::class, 'products']);
$router->post('/admin/review-kit-products/{id}', [ReviewKitAdminController::class, 'productSave']);

// Website Site Audit (build 20261227a, migration 021): subscribed
// members only (trialing/active, any plan). PlanAccessService carries
// the feature; the controller/service enforce subscription status.
$router->get('/dashboard/site-audit', [SiteAuditController::class, 'index']);
$router->post('/dashboard/site-audit/sites', [SiteAuditController::class, 'addSite']);
$router->post('/dashboard/site-audit/sites/{id}/run', [SiteAuditController::class, 'run']);
$router->post('/dashboard/site-audit/sites/{id}/delete', [SiteAuditController::class, 'deleteSite']);

return $router;
