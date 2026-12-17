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

class AuthController
{
    public function loginForm(): void
    {
        if (Auth::check()) redirect($this->homeFor(Auth::role()));
        View::render('auth/login', ['title' => 'Log in — StampGrowth']);
    }

    public function login(): void
    {
        Csrf::guard();
        $email = strtolower(trim((string)input('email')));
        $password = (string)input('password');
        if (Auth::throttled($email)) {
            flash('danger', 'Too many failed attempts. Please wait 15 minutes and try again.');
            redirect('/login');
        }
        $user = DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.email=? AND u.is_active=1', [$email]);
        if (!$user || !$user['password_hash'] || !password_verify($password, $user['password_hash'])) {
            Auth::recordAttempt($email, false);
            flash('danger', 'Invalid email or password.');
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
            flash('danger', 'Too many failed PIN attempts. Please wait 15 minutes.');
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
            flash('danger', 'Invalid business code or PIN.');
            redirect('/login');
        }
        Auth::recordAttempt($throttleKey, true);
        Auth::login($matched);
        $_SESSION['_ga_event'] = ['name' => 'login', 'params' => ['method' => 'staff_pin']];
        Auth::setActiveBusiness((int)$business['id']);
        AuditService::log('user.login_pin', (int)$business['id'], 'user', (int)$matched['id']);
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
        View::render('auth/signup', ['title' => 'Start your free trial — StampGrowth']);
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
        $_SESSION['onboarding'] = ['step' => 2, 'plan' => input('plan') ?: 'growth',
            'interval' => \App\Services\CardDesignService::normalizeInterval((string)input('interval'))];
        AuditService::log('user.signup', null, 'user', $userId);
        $gaPlan = (string)(input('plan') ?: 'growth');
        $_SESSION['_ga_event'] = ['name' => 'signup_complete', 'params' => [
            'plan' => in_array($gaPlan, ['lite', 'growth', 'premium'], true) ? $gaPlan : 'growth',
        ]];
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
        View::render('auth/customer_login', ['title' => 'Customer log in']);
    }

    public function sendOtp(): void
    {
        Csrf::guard();
        $email = strtolower(trim((string)input('email')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Please enter a valid email address.');
            redirect('/customer/login');
        }
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        DB::insert('otp_codes', [
            'email' => $email, 'code_hash' => hash('sha256', $code), 'purpose' => 'login',
            'expires_at' => date('Y-m-d H:i:s', time() + 600),
        ]);
        $magic = bin2hex(random_bytes(32));
        DB::insert('otp_codes', [
            'email' => $email, 'code_hash' => hash('sha256', $magic), 'purpose' => 'magic_link',
            'expires_at' => date('Y-m-d H:i:s', time() + 900),
        ]);
        [$subject, $body] = MailService::template('otp_login', [
            'code' => $code,
            'magic_url' => app_url('customer/magic?token=' . $magic . '&email=' . urlencode($email)),
        ]);
        MailService::queueAndSend($email, $subject, $body, '', 'otp');
        $_SESSION['otp_email'] = $email;
        if (is_demo_mode()) {
            flash('info', "Demo mode: your one-time code is $code (also queued by email). Magic link: " . app_url('customer/magic?token=' . $magic . '&email=' . urlencode($email)));
        } else {
            flash('success', 'We sent a 6-digit code and a magic link to ' . $email . '.');
        }
        redirect('/customer/login/verify');
    }

    public function verifyOtpForm(): void
    {
        View::render('auth/customer_verify', ['title' => 'Enter your code', 'email' => $_SESSION['otp_email'] ?? '']);
    }

    public function verifyOtp(): void
    {
        Csrf::guard();
        $email = strtolower(trim((string)input('email')));
        $code = trim((string)input('code'));
        $row = DB::one(
            "SELECT * FROM otp_codes WHERE email=? AND purpose='login' AND used_at IS NULL AND expires_at>NOW() ORDER BY id DESC LIMIT 1",
            [$email]
        );
        if (!$row || (int)$row['attempts'] >= 5 || !hash_equals($row['code_hash'], hash('sha256', $code))) {
            if ($row) DB::query('UPDATE otp_codes SET attempts=attempts+1 WHERE id=?', [(int)$row['id']]);
            flash('danger', 'Invalid or expired code.');
            redirect('/customer/login/verify');
        }
        DB::update('otp_codes', ['used_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$row['id']]);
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
            flash('danger', 'That magic link is invalid or has expired.');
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
