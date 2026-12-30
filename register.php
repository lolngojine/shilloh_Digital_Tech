<?php
// Students create their own account here. Once SMS is set up, the phone number is
// confirmed with a texted code, and can then be used to sign in.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/sms.php';

$next = safe_next(query_str('next'));
if ($u = current_user()) redirect($next ?? home_for($u));

$sms = sms_ready();
$badPhone = 'Enter a valid phone number, for example 0712345678. Numbers outside Kenya start with + and the country code.';
$taken = 'This phone number already has an account. Sign in instead.';
$errors = [];
$p = [];
$sent = null;

if (is_post() && $sms && post('action') === 'send') {
    $phone = normal_phone(post('phone'));
    $sent = code_reply(match (true) {
        !$phone => sms_fail($badPhone),
        (bool)val('SELECT 1 FROM users WHERE verified_phone = ?', [$phone]) => sms_fail($taken),
        default => request_sms_code($phone, 'register'),
    });
} elseif (is_post()) {
    $p = posted_name($errors);
    $email = strtolower(post('email'));
    $pw = post_raw('password');
    $phone = normal_phone(post('phone'));
    $codeId = null;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if (!$phone) $errors['phone'] = $badPhone;
    elseif ($sms && val('SELECT 1 FROM users WHERE verified_phone = ?', [$phone])) $errors['phone'] = $taken;
    elseif ($sms && !($codeId = check_sms_code($phone, 'register', post('code')))) {
        $errors['code'] = post('code') === '' ? 'Press Get code, then type the 6-digit code we text you.' : 'That code is not correct or has expired. Press Get code for a new one.';
    }
    $errors += password_errors($pw, post_raw('password2'));
    if (!post('agree')) $errors['agree'] = 'Tick the box to agree to how we use your details.';
    if (!$errors) {
        try {
            q('INSERT INTO users (name, first_name, middle_name, last_name, email, phone, verified_phone, institution, course, reg_number, id_number, password_hash)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                $p['name'], $p['first_name'], $p['middle_name'] ?: null, $p['last_name'], $email, post('phone', 30), $codeId ? $phone : null,
                post('institution', 120) ?: null, post('course', 120) ?: null, post('reg_number', 60) ?: null, post('id_number', 40) ?: null,
                password_hash($pw, PASSWORD_DEFAULT),
            ]);
            if ($codeId) spend_sms_code($codeId);
            login(row('SELECT * FROM users WHERE email = ?', [$email]));
            flash('Your account is ready.' . ($codeId ? ' Next time you can also sign in with a code sent to ' . show_phone($phone) . '.' : ''));
            redirect($next ?? 'student/index.php');
        } catch (PDOException $ex) {
            if (!is_duplicate($ex)) throw $ex;
            if (val('SELECT 1 FROM users WHERE email = ?', [$email])) $errors['email'] = 'An account with this email already exists. Sign in instead.';
            else $errors['phone'] = $taken;
        }
    }
}

public_header('Register'); ?>
<section class="auth-box wide">
  <h1>Register</h1>
  <p>You need an account to book an appointment, join a training or reserve a seat in a session.
    Your certificate is printed from these details, so enter your names as they appear on your national ID or passport.</p>
  <ol class="auth-steps" aria-label="Steps">
    <li>Your details</li>
    <?php if ($sms): ?><li>Confirm your phone</li><?php endif ?>
    <li>Choose a password</li>
  </ol>
  <?php errors_box($errors) ?>
  <form method="post" class="form-card">
    <?php
    echo csrf_field();
    name_fields($p);
    row_start('Contact');
    field('email', 'Email', post('email'), 'email', 'required autocomplete="email"');
    field('phone', 'Phone number', post('phone'), 'tel', 'required maxlength="30" autocomplete="tel"',
        $sms ? 'We text a code to this number. You can then sign in with it.' : 'WhatsApp if possible, for example 0712 345 678.');
    row_end();
    if ($sms) {
        row_start('Confirm your phone number');
        code_field($sent);
        row_end();
    }
    row_start('Studies (optional)');
    field('institution', 'School or employer', post('institution'), 'text', 'maxlength="120" autocomplete="organization"');
    field('course', 'Course of study', post('course'), 'text', 'maxlength="120"');
    field('reg_number', 'Registration number', post('reg_number'), 'text', 'maxlength="60"', 'For JKUAT and other university students.');
    field('id_number', 'National ID or passport number', post('id_number'), 'text', 'maxlength="40"', 'Lets employers check your certificate is yours.');
    row_end();
    row_start('Password');
    field('password', 'Password', '', 'password', 'required minlength="10" autocomplete="new-password"', 'At least 10 characters.');
    field('password2', 'Repeat password', '', 'password', 'required autocomplete="new-password"');
    row_end();
    ?>
    <label class="check"><input type="checkbox" name="agree" value="1" required<?= post('agree') ? ' checked' : '' ?><?= error_attrs('agree') ?>>
      <span>I agree that Shilloh Digital Tech keeps these details to run my trainings, print my certificates and contact me about my bookings.<?php field_error('agree') ?></span></label>
    <button class="btn">Register</button>
  </form>
  <p>Already have an account? <a class="link" href="<?= url('login.php' . ($next ? '?next=' . urlencode($next) : '')) ?>">Sign in</a></p>
</section>
<?php public_footer();
