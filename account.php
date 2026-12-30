<?php
// Any signed-in person can edit their own details and password here.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/photos.php';
$u = require_login();
$student = is_learner($u);
$admin = is_admin($u);
$email = $u['email'];
$errors = [];

if (is_post()) {
    if (handle_photo($u, 'Your')) redirect('account.php');
    if (post('action') === 'password') {
        if (!password_verify(post_raw('current'), $u['password_hash'])) $errors['current'] = 'Your current password is not correct.';
        elseif ($bad = password_errors(post_raw('password'), post_raw('password2'))) $errors = $bad;
        else {
            $hash = password_hash(post_raw('password'), PASSWORD_DEFAULT);
            q('UPDATE users SET password_hash = ? WHERE id = ?', [$hash, $u['id']]);
            q('DELETE FROM login_codes WHERE user_id = ?', [$u['id']]);
            session_regenerate_id(true);
            $_SESSION['pw'] = hash('sha256', $hash);
            flash('Your password is changed. Other devices have been signed out.');
            redirect('account.php');
        }
    } elseif ($admin && post('action') === 'email') {
        // The email is the sign-in name, so changing it needs the password.
        $email = strtolower(post('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
        if (!password_verify(post_raw('current'), $u['password_hash'])) $errors['current'] = 'Your current password is not correct.';
        if (!$errors) {
            try {
                q('UPDATE users SET email = ? WHERE id = ?', [$email, $u['id']]);
                q('DELETE FROM login_codes WHERE user_id = ?', [$u['id']]);
                audit("changed their email from {$u['email']} to $email");
                flash("Your email is changed. Sign in with $email from now on.");
                redirect('account.php');
            } catch (PDOException $ex) {
                if (!is_duplicate($ex)) throw $ex;
                $errors['email'] = 'That email already has an account.';
            }
        }
    } else {
        $p = posted_name($errors);
        if ((post('phone') !== '' || $student) && !whatsapp(post('phone'))) $errors['phone'] = 'Enter a valid phone number, for example 0712345678.';
        if (!$errors) {
            q('UPDATE users SET name = ?, first_name = ?, middle_name = ?, last_name = ?, phone = ?, id_number = ? WHERE id = ?',
                [$p['name'], $p['first_name'], $p['middle_name'] ?: null, $p['last_name'], post('phone', 30) ?: null, post('id_number', 40) ?: null, $u['id']]);
            // A new number has not been confirmed by SMS, so it cannot be used to sign in yet.
            q('UPDATE users SET verified_phone = NULL WHERE id = ? AND NOT (verified_phone <=> ?)', [$u['id'], normal_phone(post('phone'))]);
            if ($student) q('UPDATE users SET institution = ?, course = ?, reg_number = ? WHERE id = ?',
                [post('institution', 120) ?: null, post('course', 120) ?: null, post('reg_number', 60) ?: null, $u['id']]);
            flash('Your details are saved.');
            redirect('account.php');
        }
        $u = array_merge($u, $p);
        foreach (['phone', 'institution', 'course', 'reg_number', 'id_number'] as $k) $u[$k] = post($k);
    }
}

app_header('My account', 'account.php'); ?>
<h1>My account</h1>
<?php errors_box($errors) ?>
<div class="two-col">
  <form method="post" class="form-card span-all">
    <h2>Details</h2>
    <?php
    field_errors(post('action') === '' ? $errors : []); // several forms share this page, so each shows only its own errors
    echo csrf_field();
    echo '<p>Role: ' . e(ROLES[$u['role']][0]) . '</p>';
    name_fields($u);
    row_start('Contact');
    if (!$admin) field('email', 'Email', $u['email'], 'email', 'disabled', 'Ask an admin if this needs to change.');
    field('phone', 'Phone', $u['phone'], 'tel', 'maxlength="30" autocomplete="tel"');
    row_end();
    row_start($student ? 'Studies' : 'Identity');
    if ($student) {
        field('institution', 'School or employer', $u['institution'], 'text', 'maxlength="120"');
        field('course', 'Course of study', $u['course'], 'text', 'maxlength="120"');
        field('reg_number', 'Registration number (optional)', $u['reg_number'], 'text', 'maxlength="60"');
    }
    field('id_number', 'National ID or passport number (optional)', $u['id_number'], 'text', 'maxlength="40"', 'Used to check certificates.');
    row_end();
    ?>
    <button class="btn">Save details</button>
  </form>
  <section class="form-card">
    <h2>Profile photo</h2>
    <p>Shown beside your name to the team<?= $student ? ' and your trainers' : '' ?>.</p>
    <?php photo_form($u) ?>
  </section>
  <?php if ($admin): ?>
  <form method="post" class="form-card">
    <h2>Email</h2>
    <input type="hidden" name="action" value="email">
    <?php
    field_errors(post('action') === 'email' ? $errors : []);
    echo csrf_field();
    field('email', 'Email', $email, 'email', 'required maxlength="190" autocomplete="username"', 'You sign in with this address.');
    field('current', 'Current password', '', 'password', 'required autocomplete="current-password"');
    ?>
    <button class="btn">Change email</button>
  </form>
  <?php endif ?>
  <form method="post" class="form-card">
    <h2>Password</h2>
    <input type="hidden" name="action" value="password">
    <?php
    field_errors(post('action') === 'password' ? $errors : []);
    echo csrf_field();
    field('current', 'Current password', '', 'password', 'required autocomplete="current-password"');
    field('password', 'New password', '', 'password', 'required minlength="10" autocomplete="new-password"', 'At least 10 characters.');
    field('password2', 'Repeat new password', '', 'password', 'required autocomplete="new-password"');
    ?>
    <button class="btn">Change password</button>
  </form>
</div>
<?php app_footer();
