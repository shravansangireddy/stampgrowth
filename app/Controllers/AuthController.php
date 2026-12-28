<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Services\AuditService;
use App\Services\MailService;
use App\Services\TotpService;
use App\Services\CrmService;
use App\Services\StaffInviteService;

class AuthController
{
    public function loginForm(): void
    {
        if (Auth::check()) redirect($this->homeFor(Auth::role()));
        // 20261224b: a failed login returns here with its error tied to the
        // form (and the email/business code kept, never the password/PIN)
        // instead of a detached flash banner.
        $loginError = $_SESSION['_login_error'] ?? null;
        unset($_SESSION['_login_error']);
        View::render('auth/login', ['title' => 'Log in — StampGrowth', 'loginError' => $loginError]);
    }

    public function login(): void
    {
        Csrf::guard();
        $email = strtolower(trim((string)input('email')));
        $password = (string)input('password');
        if (Auth::throttled($email)) {
            $_SESSION['_login_error'] = ['tab' => 'email', 'email' => $email,
                'message' => 'Too many failed attempts. Please wait 15 minutes and try again.'];
            redirect('/login');
        }
        $user = DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email=? AND u.is_active=1', [$email]);
        if (!$user || !$user['password_hash'] || !password_verify($password, $user['password_hash'])) {
            Auth::recordAttempt($email, false);
            // Generic wording on purpose: never reveal whether the email
            // exists. The email is kept so it need not be retyped.
            $_SESSION['_login_error'] = ['tab' => 'email', 'email' => $email,
                'message' => 'Invalid email or password. Check both and try again.'];
            redirect('/login');
        }
        if (!empty($user['totp_enabled']) && $user['totp_secret']) {
            $_SESSION['pending_2fa_user_id'] = (int)$user['id'];
            redirect('/login/2fa');
        }
        Auth::recordAttempt($email, true);
        Auth::login($user);
        $_SESSION['_ga_event'] = ['name' => 'login', 'params' => ['method' => 'password']];
        AuditService::log('user.login', null, 'user', (int)$user['id']);
        redirect($this->homeFor($user['role_slug']));
    }

    public function twoFactorForm(): void
    {
        if (empty($_SESSION['pending_2fa_user_id'])) redirect('/login');
        View::render('auth/two_factor', ['title' => 'Two-factor authentication']);
    }

    public function twoFactorVerify(): void
    {
        Csrf::guard();
        $userId = (int)($_SESSION['pending_2fa_user_id'] ?? 0);
        if (!$userId) redirect('/login');
        $user = DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$userId]);
        if (!$user || !TotpService::verify((string)$user['totp_secret'], (string)input('code'))) {
            Auth::recordAttempt($user['email'] ?? '', false);
            flash('danger', 'Invalid authentication code.');
            redirect('/login/2fa');
        }
        unset($_SESSION['pending_2fa_user_id']);
        Auth::recordAttempt($user['email'], true);
        Auth::login($user);
        $_SESSION['_ga_event'] = ['name' => 'login', 'params' => ['method' => 'password_2fa']];
        redirect($this->homeFor($user['role_slug']));
    }

    /** Staff login: business code + 4-digit PIN. */
    public function staffPinLogin(): void
    {
        Csrf::guard();
        $code = strtoupper(trim((string)input('business_code')));
        $pin = trim((string)input('pin'));
        $throttleKey = 'pin:' . $code;
        if (Auth::throttled($throttleKey)) {
            $_SESSION['_login_error'] = ['tab' => 'pin', 'business_code' => $code,
                'message' => 'Too many failed PIN attempts. Please wait 15 minutes.'];
            redirect('/login');
        }
        $business = DB::one('SELECT * FROM businesses WHERE business_code=? AND status=\'active\'', [$code]);
        $matched = null;
        if ($business && preg_match('/^\d{4}$/', $pin)) {
            $staff = DB::all(
                "SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id
                 JOIN business_users bu ON bu.user_id=u.id AND bu.business_id=? AND bu.is_active=1
                 WHERE u.pin_hash IS NOT NULL AND u.is_active=1",
                [(int)$business['id']]
            );
            foreach ($staff as $candidate) {
                if (password_verify($pin, $candidate['pin_hash'])) { $matched = $candidate; break; }
            }
        }
        if (!$matched) {
            Auth::recordAttempt($throttleKey, false);
            $_SESSION['_login_error'] = ['tab' => 'pin', 'business_code' => $code,
                'message' => 'Invalid business code or PIN. Check both and try again.'];
            redirect('/login');
        }
        Auth::recordAttempt($throttleKey, true);
        Auth::login($matched);
        $_SESSION['_ga_event'] = ['name' => 'login', 'params' => ['method' => 'staff_pin']];
        Auth::setActiveBusiness((int)$business['id']);
        AuditService::log('user.login_pin', (int)$business['id'], 'user', (int)$matched['id']);
        redirect('/staff');
    }

    /** Public staff-invite accept page (link emailed by the owner). */
    public function staffInviteForm(array $params): void
    {
        $invite = StaffInviteService::findByToken((string)$params['token']);
        View::render('auth/staff_invite', [
            'title' => 'Accept staff invitation — StampGrowth',
            'invite' => $invite, 'token' => (string)$params['token'],
            'error' => $_SESSION['_invite_error'] ?? null,
        ]);
        unset($_SESSION['_invite_error']);
    }

    public function staffInviteAccept(array $params): void
    {
        Csrf::guard();
        $invite = StaffInviteService::findByToken((string)$params['token']);
        if (!$invite) {
            $_SESSION['_invite_error'] = 'This invitation link is no longer valid. Ask the owner to resend it.';
            redirect('/staff/invite/' . $params['token']);
        }
        try {
            $user = StaffInviteService::accept($invite, (string)input('password'), trim((string)input('pin')));
        } catch (\RuntimeException $e) {
            $_SESSION['_invite_error'] = $e->getMessage();
            redirect('/staff/invite/' . $params['token']);
        }
        Auth::login($user);
        flash('success', 'Welcome to ' . $invite['business_name'] . '. You are signed in.');
        redirect('/staff');
    }

    public function logout(): void
    {
        Csrf::guard();
        AuditService::log('user.logout');
        Auth::logout();
        redirect('/');
    }

    public function signupForm(): void
    {
        // 20261224c: recap the selected plan + interval + price on signup.
        $wanted = strtolower(trim((string)($_GET['plan'] ?? 'growth')));
        $selectedPlan = null;
        try { $selectedPlan = DB::one('SELECT * FROM plans WHERE slug=? AND is_active=1', [$wanted]); }
        catch (\Throwable $e) { /* signup must render without DB */ }
        View::render('auth/signup', ['title' => 'Start Your 14-Day Free Trial | StampGrowth', 'metaDescription' => 'Set up a digital stamp card for your shop in minutes. $0 today, charged only if you stay past the 14-day trial. Cancel anytime.', 'selectedPlan' => $selectedPlan]);
    }

    /** Step 1 of onboarding: create the owner account, then continue the wizard. */
    public function signup(): void
    {
        Csrf::guard();
        $name = trim((string)input('name'));
        $email = strtolower(trim((string)input('email')));
        $password = (string)input('password');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
            flash('danger', 'Please enter your name, a valid email and a password of at least 8 characters.');
            redirect('/signup');
        }
        if (DB::one('SELECT id FROM users WHERE email=?', [$email])) {
            flash('danger', 'An account with that email already exists. Try logging in.');
            redirect('/signup');
        }
        $roleId = (int)DB::scalar("SELECT id FROM roles WHERE slug='owner'");
        $userId = DB::insert('users', [
            'role_id' => $roleId, 'name' => $name, 'email' => $email,
            'phone' => trim((string)input('phone')) ?: null,
            'password_hash' => Auth::hashPassword($password),
        ]);
        $user = DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$userId]);
        Auth::login($user);
        // Business referral attribution (from /r/{code} cookie/session).
        $refCode = $_SESSION['referral_code'] ?? ($_COOKIE['ls_ref'] ?? null);
        if ($refCode) {
            $referrer = DB::one('SELECT id FROM businesses WHERE referral_code=?', [strtoupper((string)$refCode)]);
            if ($referrer) $_SESSION['referred_by_business_id'] = (int)$referrer['id'];
        }
        CrmService::upsertLead([
            'name' => $name, 'email' => $email, 'phone' => trim((string)input('phone')) ?: null,
            'source' => $refCode ? 'referral' : 'signup', 'status' => 'lead',
        ]);
        // Validate against active plans, so reviews (20261220e) and any
        // future plan work without another hard-coded list.
        $wanted = strtolower(trim((string)(input('plan') ?: 'growth')));
        $planRow = null;
        try { $planRow = DB::one('SELECT slug FROM plans WHERE slug=? AND is_active=1', [$wanted]); } catch (\Throwable $e) {}
        $planSlug = $planRow ? (string)$planRow['slug'] : 'growth';
        $_SESSION['onboarding'] = ['step' => 2, 'plan' => $planSlug,
            'interval' => \App\Services\CardDesignService::normalizeInterval((string)input('interval'))];
        AuditService::log('user.signup', null, 'user', $userId);
        $_SESSION['_ga_event'] = ['name' => 'signup_complete', 'params' => ['plan' => $planSlug]];
        redirect('/onboarding');
    }

    public function forgotForm(): void
    {
        View::render('auth/forgot', ['title' => 'Reset your password']);
    }

    public function forgot(): void
    {
        Csrf::guard();
        $email = strtolower(trim((string)input('email')));
        $user = DB::one('SELECT * FROM users WHERE email=?', [$email]);
        if ($user) {
            $token = bin2hex(random_bytes(32));
            DB::insert('password_resets', [
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'expires_at' => date('Y-m-d H:i:s', time() + 3600),
            ]);
            [$subject, $body] = MailService::template('password_reset', [
                'name' => e($user['name']),
                'reset_url' => app_url('reset-password?token=' . $token . '&email=' . urlencode($email)),
            ]);
            MailService::queueAndSend($email, $subject, $body, $user['name'], 'password_reset');
            if (is_demo_mode()) {
                flash('info', 'Demo mode reset link: ' . app_url('reset-password?token=' . $token . '&email=' . urlencode($email)));
            }
        }
        flash('success', 'If that email has an account, a reset link is on its way.');
        redirect('/forgot-password');
    }

    public function resetForm(): void
    {
        View::render('auth/reset', ['title' => 'Choose a new password', 'token' => input('token'), 'email' => input('email')]);
    }

    public function reset(): void
    {
        Csrf::guard();
        $email = strtolower(trim((string)input('email')));
        $token = (string)input('token');
        $password = (string)input('password');
        if (strlen($password) < 8) {
            flash('danger', 'Password must be at least 8 characters.');
            redirect('/reset-password?token=' . urlencode($token) . '&email=' . urlencode($email));
        }
        $row = DB::one(
            'SELECT * FROM password_resets WHERE email=? AND token_hash=? AND used_at IS NULL AND expires_at>NOW() ORDER BY id DESC LIMIT 1',
            [$email, hash('sha256', $token)]
        );
        if (!$row) {
            flash('danger', 'That reset link is invalid or has expired.');
            redirect('/forgot-password');
        }
        DB::update('users', ['password_hash' => Auth::hashPassword($password)], 'email=?', [$email]);
        DB::update('password_resets', ['used_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$row['id']]);
        flash('success', 'Password updated. Please log in.');
        redirect('/login');
    }

    // ---------- Customer passwordless (OTP + magic link) ----------
    public function customerLoginForm(): void
    {
        $customerError = $_SESSION['_customer_login_error'] ?? null;
        unset($_SESSION['_customer_login_error']);
        View::render('auth/customer_login', [
            'title' => 'Customer login — StampGrowth',
            'email' => $customerError['email'] ?? ($_SESSION['otp_email'] ?? ''),
            'customerError' => $customerError,
        ]);
    }

    /**
     * Issue a login code + magic link. Also serves the verify page's resend
     * button, so the email may come from the session alone.
     *
     * 20261217d, after "still not receiving OTP": this used to flash
     * "we sent your code" no matter what the mail server did, had no resend
     * at all (the link just went back to an empty login form), and put no
     * limit on requests — so a customer who didn't see the first email kept
     * asking, each request quietly invalidated the code before it because
     * verify only accepted the newest one, and the delayed emails that did
     * arrive were already dead. Now delivery is checked and reported
     * honestly, a 45-second cooldown protects the code already in flight,
     * and verify accepts any code that's still within its window.
     */
    public function sendOtp(): void
    {
        Csrf::guard();
        $email = strtolower(trim((string)input('email', '')));
        if ($email === '') $email = strtolower(trim((string)($_SESSION['otp_email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['_customer_login_error'] = ['email' => $email,
                'message' => 'Please enter a valid email address, like you@example.com.'];
            redirect('/customer/login');
        }
        $_SESSION['otp_email'] = $email;
        $recent = DB::one(
            "SELECT COUNT(*) AS n, MAX(created_at) AS last_at FROM otp_codes
             WHERE email=? AND purpose='login' AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
            [$email]
        );
        $lastAge = !empty($recent['last_at']) ? time() - strtotime((string)$recent['last_at']) : PHP_INT_MAX;
        if ($lastAge < 45) {
            flash('info', 'A code for ' . $email . ' was just sent, and it stays valid for 15 minutes. Give it a moment and check Spam or Promotions — you can ask for another in ' . max(1, 45 - $lastAge) . ' seconds.');
            redirect('/customer/login/verify');
        }
        if ((int)($recent['n'] ?? 0) >= 10) {
            flash('danger', 'Too many codes requested for ' . $email . ' in the last hour. The most recent code still works for 15 minutes from when it was sent; please wait a little before asking for another.');
            redirect('/customer/login/verify');
        }
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        DB::insert('otp_codes', [
            'email' => $email, 'code_hash' => hash('sha256', $code), 'purpose' => 'login',
            'expires_at' => date('Y-m-d H:i:s', time() + 900),
        ]);
        $magic = bin2hex(random_bytes(32));
        DB::insert('otp_codes', [
            'email' => $email, 'code_hash' => hash('sha256', $magic), 'purpose' => 'magic_link',
            'expires_at' => date('Y-m-d H:i:s', time() + 900),
        ]);
        $magicUrl = app_url('customer/magic?token=' . $magic . '&email=' . urlencode($email));
        [$subject, $body] = MailService::template('otp_login', [
            'code' => $code,
            'magic_url' => $magicUrl,
            // Fallbacks, so a missing template row can never send an empty email.
            'subject' => 'Your StampGrowth code: ' . $code,
            'body' => '<p>Your one-time code is <strong>' . $code . '</strong> (valid 15 minutes).</p>'
                . '<p>Or tap this magic link: <a href="' . e($magicUrl) . '">Open my cards</a></p>',
        ]);
        // Seeded template still says 10 minutes; codes now live for 15.
        $body = str_replace('valid 10 minutes', 'valid 15 minutes', $body);
        $result = MailService::queueAndSendResult($email, $subject, $body, '', 'otp');
        $_SESSION['otp_sent_at'] = time();
        if (is_demo_mode()) {
            flash('info', "Demo mode: your one-time code is $code (also queued by email). Magic link: " . $magicUrl);
        } elseif ($result['sent']) {
            [$from] = MailService::sender();
            flash('success', 'We sent a 6-digit code to ' . $email . ' from ' . $from . '. It works for 15 minutes — check Spam or Promotions if you don\'t see it within a minute.');
        } else {
            // The code exists and the email is queued for the cron retry, but
            // saying "sent" here is exactly what left customers refreshing
            // an inbox for a message the mail server never accepted.
            flash('danger', 'Your code is ready, but our email service didn\'t accept the message just now. We\'ll retry automatically within a few minutes — or wait a minute and tap "Resend code".');
        }
        redirect('/customer/login/verify');
    }

    public function verifyOtpForm(): void
    {
        $email = (string)($_SESSION['otp_email'] ?? '');
        $cooldown = 0;
        if ($email !== '') {
            $last = DB::scalar("SELECT MAX(created_at) FROM otp_codes WHERE email=? AND purpose='login'", [$email]);
            if ($last) $cooldown = max(0, 45 - (time() - strtotime((string)$last)));
        }
        [$from] = MailService::sender();
        $otpError = $_SESSION['_otp_error'] ?? null;
        unset($_SESSION['_otp_error']);
        View::render('auth/customer_verify', [
            'title' => 'Enter your code — StampGrowth', 'email' => $email,
            'cooldown' => $cooldown, 'from' => $from, 'otpError' => $otpError,
        ]);
    }

    public function verifyOtp(): void
    {
        Csrf::guard();
        $email = strtolower(trim((string)input('email', '')));
        if ($email === '') $email = strtolower(trim((string)($_SESSION['otp_email'] ?? '')));
        $code = preg_replace('/\D+/', '', (string)input('code'));
        // Any code still inside its window counts, not only the newest:
        // email can arrive out of order, and a resend shouldn't kill the
        // code the customer is looking at. Success burns them all.
        $rows = DB::all(
            "SELECT * FROM otp_codes WHERE email=? AND purpose='login' AND used_at IS NULL AND expires_at>NOW() ORDER BY id DESC LIMIT 5",
            [$email]
        );
        if (!$rows) {
            $_SESSION['_otp_error'] = 'That code has expired, or there isn\'t a current code for ' . $email . '. Tap "Resend code" and we\'ll email a fresh one.';
            redirect('/customer/login/verify');
        }
        if ((int)$rows[0]['attempts'] >= 5) {
            $_SESSION['_otp_error'] = 'Too many incorrect tries for this code. Tap "Resend code" to get a fresh one.';
            redirect('/customer/login/verify');
        }
        $match = null;
        foreach ($rows as $row) {
            if (hash_equals((string)$row['code_hash'], hash('sha256', $code))) { $match = $row; break; }
        }
        if (!$match) {
            DB::query('UPDATE otp_codes SET attempts=attempts+1 WHERE id=?', [(int)$rows[0]['id']]);
            $_SESSION['_otp_error'] = 'That code doesn\'t match. Check the 6 numbers in the newest email from us, or tap "Resend code".';
            redirect('/customer/login/verify');
        }
        DB::query("UPDATE otp_codes SET used_at=NOW() WHERE email=? AND purpose IN ('login','magic_link') AND used_at IS NULL", [$email]);
        $this->loginCustomer($email);
        $_SESSION['_ga_event'] = ['name' => 'login', 'params' => ['method' => 'customer_otp']];
        redirect('/wallet');
    }

    public function magicLink(): void
    {
        $email = strtolower(trim((string)input('email')));
        $token = (string)input('token');
        $row = DB::one(
            "SELECT * FROM otp_codes WHERE email=? AND purpose='magic_link' AND code_hash=? AND used_at IS NULL AND expires_at>NOW() ORDER BY id DESC LIMIT 1",
            [$email, hash('sha256', $token)]
        );
        if (!$row) {
            $_SESSION['_customer_login_error'] = ['email' => $email, 'message' => 'That magic link is invalid or has expired. Enter your email and we will send a fresh code.'];
            redirect('/customer/login');
        }
        DB::update('otp_codes', ['used_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$row['id']]);
        $this->loginCustomer($email);
        $_SESSION['_ga_event'] = ['name' => 'login', 'params' => ['method' => 'customer_magic_link']];
        redirect('/wallet');
    }

    /** Find-or-create the customer + linked user, then start a session. */
    public function loginCustomer(string $email, string $name = ''): array
    {
        $customer = DB::one('SELECT * FROM customers WHERE email=?', [$email]);
        if (!$customer) {
            $id = DB::insert('customers', [
                'name' => $name ?: ucwords(str_replace(['.', '_', '-'], ' ', explode('@', $email)[0])),
                'email' => $email,
                'consent' => 1,
                'unsubscribe_token' => bin2hex(random_bytes(24)),
            ]);
            $customer = DB::one('SELECT * FROM customers WHERE id=?', [$id]);
        }
        $user = $customer['user_id']
            ? DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [(int)$customer['user_id']])
            : DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email=?', [$email]);
        if (!$user) {
            $roleId = (int)DB::scalar("SELECT id FROM roles WHERE slug='customer'");
            $userId = DB::insert('users', ['role_id' => $roleId, 'name' => $customer['name'], 'email' => $email]);
            DB::update('customers', ['user_id' => $userId], 'id=?', [(int)$customer['id']]);
            $user = DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [$userId]);
        } elseif (!$customer['user_id']) {
            DB::update('customers', ['user_id' => (int)$user['id']], 'id=?', [(int)$customer['id']]);
        }
        Auth::login($user);
        return $customer;
    }

    private function homeFor(?string $role): string
    {
        switch ($role) {
            case 'super_admin': return '/admin';
            case 'owner':
                $user = Auth::user();
                $count = $user ? \App\Services\MyStoresService::countForUser($user) : 0;
                if ($count > 1) return '/my-stores';
                return $count === 1 ? '/dashboard' : '/onboarding';
            case 'staff': return '/staff';
            case 'customer': return '/wallet';
            default: return '/';
        }
    }
}
