<?php
// One-time setup: creates the database tables and the first owner account.
// It needs the setup_key from config.php and stops working once an owner exists.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';

$errors = [];
$key = (string)($config['setup_key'] ?? '');

if ($key !== '' && is_post()) {
    $p = posted_name($errors);
    $email = strtolower(post('email'));
    $pw = post_raw('password');
    // Forgive spaces, quotes or a comma picked up while copying the key.
    $clean = fn(string $v): string => preg_replace('/[\s\'",]+/', '', $v);
    if (!hash_equals($clean($key), $clean(post('setup_key')))) {
        sleep(1);
        $errors['setup_key'] = 'The setup key does not match. Copy only the text between the quotes after setup_key in config.php.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    $errors += password_errors($pw, post_raw('password2'));

    if (!$errors) {
        try {
            db();
        } catch (PDOException $ex) {
            if (($ex->errorInfo[1] ?? $ex->getCode()) != 1049) throw $ex;
            $dbName = str_replace('`', '', $config['db_name']);
            connect($config, false)->exec("CREATE DATABASE `$dbName` CHARACTER SET utf8mb4");
        }
        $sql = preg_replace('/^--.*$/m', '', file_get_contents(ROOT . '/database/schema.sql'));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) db()->exec($statement);

        if (val("SELECT 1 FROM users WHERE role = 'owner'")) {
            $errors[] = 'The site is already set up. Sign in instead.';
        } elseif (val('SELECT 1 FROM users WHERE email = ?', [$email])) {
            $errors['email'] = 'A student account already uses this email. Use a different email for the owner.';
        } else {
            q("INSERT INTO users (role, name, first_name, middle_name, last_name, email, password_hash) VALUES ('owner', ?, ?, ?, ?, ?, ?)",
                [$p['name'], $p['first_name'], $p['middle_name'] ?: null, $p['last_name'], $email, password_hash($pw, PASSWORD_DEFAULT)]);
            if (!val('SELECT 1 FROM trainings')) { // the training on Jane's current flyer
                q('INSERT INTO trainings (title, pathway, summary, description, mode, schedule_note, starts_on, ends_on, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                    'Linux & Security Fundamentals', 'Shilloh Digital Tech',
                    'A 6-week practical training for beginners: hands-on and career-focused.',
                    "Linux foundations and command line\nUsers, permissions and software management\nProcesses, automation and Bash scripting\nNetworking, DNS and SSH\nSecurity fundamentals, firewalls and log monitoring\nNmap, Wireshark, system hardening and a capstone project",
                    'Online and in person', '4 days a week', '2027-01-11', '2027-02-18', 'draft',
                ]);
            }
            login(row('SELECT * FROM users WHERE email = ?', [$email]));
            flash('Your site is ready. Start by adding the times you are free for appointments.');
            redirect('admin/index.php');
        }
    }
}

head_html('Set up your site'); ?>
<body class="auth">
<main class="auth-box wide">
  <h1>Set up your site</h1>
  <?php if ($key === ''): ?>
    <p>Setup is switched off. To use it, copy config.example.php to config.php and give it a setup_key.</p>
  <?php else: ?>
    <p>This creates the database and the first owner account. The owner can add other admins later.</p>
    <?php errors_box($errors) ?>
    <form method="post" class="form-card">
      <?php
      echo csrf_field();
      field('setup_key', 'Setup key', post('setup_key'), 'text', 'required autocomplete="off"', 'Copy it from config.php.');
      name_fields($p ?? [], '');
      field('email', 'Owner email', post('email'), 'email', 'required autocomplete="username"');
      field('password', 'Password', '', 'password', 'required minlength="10" autocomplete="new-password"', 'At least 10 characters.');
      field('password2', 'Repeat password', '', 'password', 'required autocomplete="new-password"');
      ?>
      <button class="btn">Set up site</button>
    </form>
  <?php endif ?>
</main>
</body>
</html>
