<?php
// Sign in with a password, or with a code texted to the phone number confirmed when registering.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/people.php';
require __DIR__ . '/includes/sms.php';

$next = safe_next(query_str('next'));
if ($u = current_user()) redirect($next ?? home_for($u));

$sms = sms_ready();
$by = $sms && (post('by') ?: query_str('by')) === 'sms' ? 'sms' : 'password';
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$errors = [];
$sent = null; // what the "Get code" button last answered

// Failed sign-ins are counted per email or phone number, and per visitor address.
function too_many_tries(string $who, string $ip): bool
{
    q('DELETE FROM login_attempts WHERE created_at < NOW() - INTERVAL 1 DAY');
    $mine = val('SELECT COUNT(*) FROM login_attempts WHERE email = ? AND ip = ? AND created_at > NOW() - INTERVAL 15 MINUTE', [$who, $ip]);
    $fromIp = val('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > NOW() - INTERVAL 15 MINUTE', [$ip]);
    return $mine >= 5 || $fromIp >= 50; // a campus shares one address, so that limit is higher
}
function failed_try(string $who, string $ip): void { q('INSERT INTO login_attempts (email, ip) VALUES (?, ?)', [$who, $ip]); }
function forget_tries(string $who, string $ip): void { q('DELETE FROM login_attempts WHERE email = ? AND ip = ?', [$who, $ip]); }
$tooMany = 'Too many failed attempts. Wait 15 minutes and try again.';
$badPhone = 'Enter a valid phone number, for example 0712345678.';

if (is_post() && $by === 'sms' && post('action') === 'send') {
    $phone = normal_phone(post('phone'));
    $sent = code_reply($phone
        ? request_sms_code($phone, 'login', (bool)val("SELECT 1 FROM users WHERE verified_phone = ? AND status = 'active'", [$phone]))
        : sms_fail($badPhone));
} elseif (is_post() && $by === 'sms') {
    $phone = normal_phone(post('phone'));
    if (!$phone) $errors['phone'] = $badPhone;
    elseif (too_many_tries($phone, $ip)) $errors[] = $tooMany;
    else {
        $user = row('SELECT * FROM users WHERE verified_phone = ?', [$phone]);
        $codeId = $user ? check_sms_code($phone, 'login', post('code')) : null;
        if ($codeId && $user['status'] === 'active' && spend_sms_code($codeId)) {
            forget_tries($phone, $ip);
            if (!$user['password_hash']) redirect(password_page($user['id']));
            login($user);
            redirect($next ?? home_for($user));
        }
        if ($codeId && $user['status'] === 'suspended') {
            $errors[] = 'This account is suspended. Please contact us.';
        } else {
            failed_try($phone, $ip);
            $errors['code'] = 'The phone number or code is not correct. If the code has expired, ask for a new one.';
        }
    }
} elseif (is_post()) {
    // The account box takes an email, or a phone number that was confirmed by SMS.
    $who = strtolower(post('account'));
    $phone = str_contains($who, '@') ? null : normal_phone($who);
    if ($phone) $who = $phone;
    if (too_many_tries($who, $ip)) {
        $errors[] = $tooMany;
    } else {
        $user = $phone ? row('SELECT * FROM users WHERE verified_phone = ?', [$phone]) : row('SELECT * FROM users WHERE email = ?', [$who]);
        // Checking a stand-in hash keeps the timing the same when the account does not exist.
        $hash = $user['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuWzTJ1vhlKFDdhXLoYXVqv1R0bHQv7Wa';
        $ok = password_verify(post_raw('password'), $hash);
        if ($ok && $user && $user['password_hash'] && $user['status'] === 'active') {
            forget_tries($who, $ip);
            login($user);
            redirect($next ?? home_for($user));
        }
        // Someone with a one-time code from an email types it in the password box.
        if ($user && $user['status'] === 'active' && code_matches($user['id'], post_raw('password'))) {
            forget_tries($who, $ip);
            redirect(password_page($user['id']));
        }
        if ($ok && $user && $user['status'] === 'suspended') {
            $errors[] = 'This account is suspended. Please contact us.';
        } else {
            failed_try($who, $ip);
            $errors[] = $sms ? 'The account or password is not correct.' : 'The email, password or code is not correct.';
        }
    }
}

// The two ways to sign in are tabs. They are links, so they work without JavaScript too.
$tab = function (string $key, string $label) use ($by, $next): string {
    $href = url('login.php?' . http_build_query(array_filter(['by' => $key, 'next' => $next])));
    return '<a href="' . e($href) . '" data-by="' . $key . '"' . ($by === $key ? ' aria-current="true"' : '') . '>' . e($label) . '</a>';
};

public_header('Sign in'); ?>
<section class="auth-box">
  <h1>Sign in</h1>
  <p class="auth-lead">Welcome back to Shilloh Digital Tech.</p>
  <?php errors_box($errors) ?>
  <div class="auth-card">
    <?php if ($sms): ?>
      <nav class="auth-tabs" aria-label="How to sign in"><?= $tab('password', 'Password') . $tab('sms', 'SMS code') ?></nav>
    <?php endif ?>

    <form method="post" class="form-card" data-pane="password"<?= $by === 'password' ? '' : ' hidden' ?>>
      <?php
      echo csrf_field() . '<input type="hidden" name="by" value="password">';
      field('account', $sms ? 'Email or phone number' : 'Email', $by === 'password' ? post('account') : '', 'text', 'required autocomplete="username"');
      field('password', 'Password', '', 'password', 'required autocomplete="current-password"', 'First time here? Type the 6-digit code from your email.');
      ?>
      <button class="btn">Sign in</button>
      <?php if ($sms): ?>
        <p class="auth-switch"><a class="link" href="<?= e(url('login.php?' . http_build_query(array_filter(['by' => 'sms', 'next' => $next])))) ?>" data-by="sms">Forgot your password? Sign in with an SMS code</a></p>
      <?php endif ?>
    </form>

    <?php if ($sms): ?>
      <form method="post" class="form-card" data-pane="sms"<?= $by === 'sms' ? '' : ' hidden' ?>>
        <?php
        echo csrf_field() . '<input type="hidden" name="by" value="sms">';
        field('phone', 'Phone number', $by === 'sms' ? post('phone') : '', 'tel', 'required maxlength="30" autocomplete="tel"', 'The number you confirmed when you registered, for example 0712 345 678.');
        code_field($sent);
        ?>
        <button class="btn">Sign in</button>
        <p class="auth-switch">You can choose a new password on your account page once you are signed in.</p>
      </form>
    <?php endif ?>
  </div>
  <p>New here? <a class="link" href="<?= url('register.php' . ($next ? '?next=' . urlencode($next) : '')) ?>">Register for a student account</a></p>
  <?php if (!$sms): ?><p>Forgot your password? <a class="link" href="<?= url() ?>#contact">Ask us for a new code</a>.</p><?php endif ?>
</section>
<?php public_footer();
