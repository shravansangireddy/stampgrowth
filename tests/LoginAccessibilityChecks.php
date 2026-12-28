<?php
/**
 * Login accessibility (build 20261224c, WCAG 2.2 AA): the three login
 * screens — owner/admin + staff PIN, customer email, customer code.
 * Pins labels, tab semantics, show/hide toggles, error wiring with the
 * email/business code kept (never password/PIN), tap-link class, hints,
 * and the resend live region. Renders the real views; no database.
 */
echo "Login accessibility\n";
\App\Core\View::$base = __DIR__ . '/../app/Views';
$_ENV['APP_ENV'] = 'production'; // keep demo-login block out of renders

$renderAuth = function (string $template, array $data = []): string {
    ob_start();
    \App\Core\View::partial($template, $data);
    return ob_get_clean();
};

// --- Owner/admin + staff PIN, clean state ---
$login = $renderAuth('auth/login');
check('login: audience wording names owners/admins, staff and customers',
    str_contains($login, 'Store owner or admin login')
    && str_contains($login, 'Staff PIN login')
    && str_contains($login, 'Customer login — open your loyalty cards'));
check('login: complete tab pattern (ids, tabpanel, aria-labelledby, roving tabindex)',
    str_contains($login, 'id="tab-btn-email"') && str_contains($login, 'id="tab-btn-pin"')
    && str_contains($login, 'id="tab-email" role="tabpanel" aria-labelledby="tab-btn-email" tabindex="0"')
    && str_contains($login, 'id="tab-pin" role="tabpanel" aria-labelledby="tab-btn-pin" tabindex="0"')
    && str_contains($login, 'aria-selected="true" tabindex="0"')
    && str_contains($login, 'aria-selected="false" tabindex="-1"'));
check('login: labels tied to fields, autocomplete kept',
    str_contains($login, '<label class="form-label" for="login-email">Email</label>')
    && str_contains($login, '<label class="form-label" for="login-password">Password</label>')
    && str_contains($login, '<label class="form-label" for="login-business_code">Business code</label>')
    && str_contains($login, '<label class="form-label" for="login-pin">4-digit PIN</label>')
    && str_contains($login, 'autocomplete="email"')
    && str_contains($login, 'autocomplete="current-password"'));
check('login: show/hide toggles for password and PIN (button, aria-pressed)',
    str_contains($login, 'type="button" data-toggle-visibility="login-password" aria-controls="login-password" aria-pressed="false" aria-label="Show password"')
    && str_contains($login, 'type="button" data-toggle-visibility="login-pin" aria-controls="login-pin" aria-pressed="false" aria-label="Show PIN"')
    && str_contains($login, 'id="login-pin" name="pin" type="password"'));
check('login: business-code and PIN hints linked, pattern titled',
    str_contains($login, 'aria-describedby="login-business-code-hint"')
    && str_contains($login, 'id="login-business-code-hint"')
    && str_contains($login, 'Business code (staff PIN login)')
    && str_contains($login, 'aria-describedby="login-pin-hint"')
    && str_contains($login, 'title="Enter your 4-number PIN"')
    && str_contains($login, '4 numbers, the PIN your manager gave you.'));
check('login: inline links carry the 44px tap class, CSRF kept',
    substr_count($login, 'class="ls-tap-link"') >= 3
    && substr_count($login, 'name="_csrf"') === 2);
check('login: no error wiring in the clean state',
    !str_contains($login, 'aria-invalid') && !str_contains($login, 'data-focus-on-load'));

// --- Failed email login: email kept, password never, error wired ---
$loginErr = $renderAuth('auth/login', ['loginError' => [
    'tab' => 'email', 'email' => 'owner@example.com',
    'message' => 'Invalid email or password. Check both and try again.',
]]);
check('login error: summary focusable, fields aria-invalid + describedby',
    str_contains($loginErr, 'id="login-email-error" tabindex="-1" data-focus-on-load')
    && substr_count($loginErr, 'aria-invalid="true" aria-describedby="login-email-error"') === 2);
check('login error: email preserved, password field empty',
    str_contains($loginErr, 'value="owner@example.com"')
    && !preg_match('/id="login-password"[^>]*value=/', $loginErr));

// --- Failed PIN login: PIN tab opens, code kept, PIN never ---
$pinErr = $renderAuth('auth/login', ['loginError' => [
    'tab' => 'pin', 'business_code' => 'SCOOP',
    'message' => 'Invalid business code or PIN. Check both and try again.',
]]);
check('PIN error: PIN tab/panel active with roving tabindex swapped',
    str_contains($pinErr, 'id="tab-btn-pin"') && str_contains($pinErr, 'aria-selected="true" tabindex="0">Staff PIN')
    && str_contains($pinErr, 'id="tab-pin" role="tabpanel"')
    && str_contains($pinErr, 'tab-pane fade show active" id="tab-pin"'));
check('PIN error: code preserved, PIN empty, fields wired to error + hints',
    str_contains($pinErr, 'value="SCOOP"')
    && !preg_match('/id="login-pin"[^>]*value=/', $pinErr)
    && str_contains($pinErr, 'id="login-pin-error" tabindex="-1" data-focus-on-load')
    && str_contains($pinErr, 'aria-describedby="login-business-code-hint login-pin-error"')
    && str_contains($pinErr, 'aria-describedby="login-pin-hint login-pin-error"'));

// --- Customer email login ---
$cust = $renderAuth('auth/customer_login', ['email' => '']);
check('customer login: clear heading, label, hint, owner cross-link',
    str_contains($cust, '<h1 class="fw-bold text-center">Customer login</h1>')
    && str_contains($cust, '<label class="form-label" for="customer_login-email">Email</label>')
    && str_contains($cust, 'aria-describedby="customer-login-hint"')
    && str_contains($cust, 'class="ls-tap-link" href="/login">Store owner login'));
$custErr = $renderAuth('auth/customer_login', [
    'email' => 'not-an-email',
    'customerError' => ['email' => 'not-an-email', 'message' => 'Please enter a valid email address, like you@example.com.'],
]);
check('customer login error: typed email kept, field wired to error',
    str_contains($custErr, 'value="not-an-email"')
    && str_contains($custErr, 'id="customer-login-error" tabindex="-1" data-focus-on-load')
    && str_contains($custErr, 'aria-describedby="customer-login-hint customer-login-error"')
    && str_contains($custErr, 'aria-invalid="true"'));

// --- Customer code screen ---
$verify = $renderAuth('auth/customer_verify', [
    'email' => 'customer@example.com', 'cooldown' => 30, 'from' => 'hello@stampgrowth.com',
]);
check('code screen: visible label, no autofocus, hint + title, autocomplete kept',
    str_contains($verify, '<label class="form-label" for="otp-code">6-digit code</label>')
    && !str_contains($verify, 'autofocus')
    && !str_contains($verify, 'visually-hidden" for="otp-code"')
    && str_contains($verify, 'autocomplete="one-time-code"')
    && str_contains($verify, 'title="Enter the 6 numbers from your email"')
    && str_contains($verify, 'aria-describedby="otp-code-hint"'));
check('code screen: resend disabled with countdown description + polite live region',
    str_contains($verify, 'id="otp-resend" aria-describedby="otp-cooldown" disabled')
    && str_contains($verify, 'You can ask for another code in 30 seconds.')
    && str_contains($verify, 'id="otp-resend-status" role="status" aria-live="polite"')
    && str_contains($verify, "status.textContent = 'You can now ask for another code.'")
    && str_contains($verify, 'class="ls-tap-link" href="/customer/login">Use a different email'));
$verifyErr = $renderAuth('auth/customer_verify', [
    'email' => 'customer@example.com', 'cooldown' => 0, 'from' => '',
    'otpError' => "That code doesn't match. Check the 6 numbers in the newest email from us, or tap \"Resend code\".",
]);
check('code error: summary focusable, code field wired to hint + error',
    str_contains($verifyErr, 'id="otp-error" tabindex="-1" data-focus-on-load')
    && str_contains($verifyErr, 'aria-describedby="otp-code-hint otp-error"')
    && str_contains($verifyErr, 'aria-invalid="true"'));

// --- Controller + CSS + JS wiring (source pins) ---
$auth = file_get_contents(__DIR__ . '/../app/Controllers/AuthController.php');
check('controller: failures return inline errors, generic wording, no password kept',
    str_contains($auth, "'message' => 'Invalid email or password. Check both and try again.'")
    && str_contains($auth, "'message' => 'Invalid business code or PIN. Check both and try again.'")
    && str_contains($auth, "\$_SESSION['_otp_error']")
    && str_contains($auth, "\$_SESSION['_customer_login_error']")
    && !str_contains($auth, "flash('danger', 'Invalid email or password.')")
    && !str_contains($auth, "'password' => \$password"));
$css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('css: input borders and placeholders darkened, tap-link 44px',
    str_contains($css, '.form-control,.form-select{border-color:#6b7280}')
    && str_contains($css, '.form-control::placeholder{color:#4b5563;opacity:1}')
    && str_contains($css, '.ls-tap-link{display:inline-flex;align-items:center;min-height:44px'));
$js = file_get_contents(__DIR__ . '/../public/assets/js/app.js');
check('js: focus-to-error, visibility toggles, tab arrow keys',
    str_contains($js, "document.querySelector('[data-focus-on-load]')")
    && str_contains($js, "querySelectorAll('[data-toggle-visibility]')")
    && str_contains($js, "e.key === 'ArrowRight'") && str_contains($js, "e.key === 'Home'"));
$version = json_decode(file_get_contents(__DIR__ . '/../public/version.json'), true);
check('build bumped to 20261228d', ($version['build'] ?? '') === '20261228d');
foreach (['main', 'admin', 'app', 'staff', 'wallet'] as $layout) {
    $body = file_get_contents(__DIR__ . "/../app/Views/layouts/$layout.php");
    check("layout $layout cache-busts 20261228d",
        str_contains($body, 'app.css?v=20261228d') && str_contains($body, 'app.js?v=20261228d')
        && !str_contains($body, '20261224a'));
}
