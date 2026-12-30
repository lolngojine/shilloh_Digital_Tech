<?php
// Opened after signing in with a one-time code: a new person, or a password reset.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$user = row("SELECT u.* FROM user_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.expires_at > NOW() AND u.status = 'active'", [hash('sha256', query_str('token'))]);
$errors = [];
if ($user && is_post()) {
    $pw = post_raw('password');
    if ($bad = password_errors($pw, post_raw('password2'))) $errors = $bad;
    // Deleting the link first means it can only ever be used once.
    elseif (q('DELETE FROM user_tokens WHERE token_hash = ?', [hash('sha256', query_str('token'))])->rowCount() === 1) {
        q('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), $user['id']]);
        q('DELETE FROM login_codes WHERE user_id = ?', [$user['id']]);
        q('DELETE FROM login_attempts WHERE email = ?', [$user['email']]);
        $user = row('SELECT * FROM users WHERE id = ?', [$user['id']]);
        login($user);
        flash('Your password is saved and you are signed in.');
        redirect(home_for($user));
    } else {
        $user = null;
    }
}

public_header('Choose a password'); ?>
<section class="auth-box">
  <h1>Choose a password</h1>
  <?php if (!$user): ?>
    <p>This page has expired. <a class="link" href="<?= url('login.php') ?>">Sign in with your one-time code</a> again, or ask us for a new one.</p>
  <?php else: ?>
    <p>For <?= e($user['name']) ?> (<?= e($user['email']) ?>).</p>
    <?php errors_box($errors) ?>
    <form method="post" class="form-card">
      <?php
      echo csrf_field();
      field('password', 'New password', '', 'password', 'required minlength="10" autocomplete="new-password"', 'At least 10 characters.');
      field('password2', 'Repeat password', '', 'password', 'required autocomplete="new-password"');
      ?>
      <button class="btn">Save password</button>
    </form>
  <?php endif ?>
</section>
<?php public_footer();
