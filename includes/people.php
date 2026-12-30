<?php
// Creating accounts, one-time codes, admitting students to a training, and attendance.
declare(strict_types=1);
require_once __DIR__ . '/mail.php';

const CODE_DAYS = 3;
const CODE_TRIES = 10; // wrong guesses before a code stops working
const MAX_IMPORT = 200;

// ---------- Who may do what ----------

// Admins can give any role except owner.
function roles_given_by(array $actor): array
{
    $roles = array_map(fn($r) => "{$r[0]}: {$r[1]}", ROLES);
    if ($actor['role'] !== 'owner') unset($roles['owner']);
    return $roles;
}
// Only owners can act on owners and admins. Nobody can act on themselves, so an owner always remains.
function can_manage(array $actor, array $target): bool
{
    return $actor['id'] !== $target['id'] && ($actor['role'] === 'owner' || (is_admin($actor) && !is_admin($target)));
}

// ---------- Accounts and one-time codes ----------

// Adds an account without a password. $p holds the name parts from posted_name().
// Returns its id, or null when the email is taken.
function create_account(string $role, array $p, string $email, string $phone = '', string $reg = ''): ?int
{
    try {
        q('INSERT INTO users (role, name, first_name, middle_name, last_name, email, phone, reg_number) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$role, full_name($p), $p['first_name'], $p['middle_name'] ?: null, $p['last_name'], $email, $phone ?: null, $reg ?: null]);
        return (int)db()->lastInsertId();
    } catch (PDOException $ex) {
        if (is_duplicate($ex)) return null;
        throw $ex;
    }
}
// Emails a new one-time code, replacing any earlier one. If the email cannot be sent,
// the code is shown once to the person who asked for it, so they can pass it on.
function send_code(int $userId, string $training = ''): bool
{
    $u = row('SELECT * FROM users WHERE id = ?', [$userId]);
    $code = sprintf('%06d', random_int(0, 999999));
    q('REPLACE INTO login_codes (user_id, code_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ? DAY)', [$userId, password_hash($code, PASSWORD_DEFAULT), CODE_DAYS]);
    $why = $u['password_hash']
        ? 'Use this code to sign in and choose a new password.'
        : 'An account has been created for you at Shilloh Digital Tech. Your role is: ' . ROLES[$u['role']][0] . '.'
            . ($training !== '' ? "\nYou have been added to: $training." : '');
    $sent = send_mail($u['email'], $u['name'], 'Your Shilloh Digital Tech sign-in code', "Hello {$u['name']},\n\n$why\n\n"
        . "Your one-time code: $code\n\n"
        . 'Sign in at: ' . full_url('login.php') . "\nEmail: {$u['email']}\nPassword: type the one-time code\n\n"
        . 'You will then choose your own password. The code works for ' . CODE_DAYS . " days.\n\n"
        . "Do not share this code. If you did not expect this email, you can ignore it.\n\nShilloh Digital Tech\n");
    if (!$sent) $_SESSION['codes'][] = "{$u['name']}: sign in at " . full_url('login.php') . " with {$u['email']} and the one-time code $code";
    return $sent;
}
function send_code_and_say_so(int $userId, string $training = ''): void
{
    if (send_code($userId, $training)) flash('A one-time code has been emailed to ' . val('SELECT email FROM users WHERE id = ?', [$userId]) . '.');
}
// Checks a code typed into the sign-in form. It stays usable until a password is chosen.
function code_matches(int $userId, string $typed): bool
{
    $typed = preg_replace('/\s/', '', $typed);
    if (!preg_match('/^\d{6}$/D', $typed)) return false;
    // Counting the try before checking stops many guesses being sent at the same moment.
    if (!q('UPDATE login_codes SET tries = tries + 1 WHERE user_id = ? AND expires_at > NOW() AND tries < ?', [$userId, CODE_TRIES])->rowCount()) return false;
    if (!password_verify($typed, (string)val('SELECT code_hash FROM login_codes WHERE user_id = ?', [$userId]))) return false;
    q('UPDATE login_codes SET tries = 0 WHERE user_id = ?', [$userId]);
    return true;
}
function change_role(array $target, string $role): void
{
    q('UPDATE users SET role = ? WHERE id = ?', [$role, $target['id']]);
    if (!in_array($role, TEACHING_ROLES, true)) q('DELETE FROM training_staff WHERE user_id = ?', [$target['id']]);
    audit("changed {$target['email']} from {$target['role']} to $role");
    flash("{$target['name']} now has the role: " . ROLES[$role][0] . '.');
}

function role_form(array $person, array $roles): void
{
    echo '<form method="post" class="inline role-form" data-confirm="Change the role of ' . e($person['name']) . '?">' . csrf_field()
        . '<input type="hidden" name="action" value="role"><input type="hidden" name="id" value="' . $person['id'] . '">';
    choose('role', 'Role', array_map(fn($r) => $r[0], array_intersect_key(ROLES, $roles)), $person['role']);
    echo '<button class="btn-plain">Change role</button></form>';
}

// ---------- Admitting students to a training ----------

// Adds one person by email, creating the account if it is new. $p holds first_name, middle_name
// and last_name; they are only needed for a new account. Returns an error message, or null.
function admit(array $training, array $p, string $email, string $phone = '', string $reg = ''): ?string
{
    $email = strtolower($email);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) return 'Not a valid email address.';
    $u = row('SELECT * FROM users WHERE email = ?', [$email]);
    if ($u) {
        if (!is_learner($u)) return 'This email belongs to someone who is not a student.';
        if ($u['status'] !== 'active') return 'This account is suspended.';
        if ($err = enrol($training['id'], $u['id'], 'approved')) return $err;
        send_mail($u['email'], $u['name'], "You have been added to {$training['title']}",
            "Hello {$u['name']},\n\nYou have been added to {$training['title']}.\n\nSee your classes: " . full_url('student/index.php') . "\n\nShilloh Digital Tech\n");
        return null;
    }
    $p = array_map(fn($v) => clean_name((string)$v), $p + ['first_name' => '', 'middle_name' => '', 'last_name' => '']);
    foreach (array_keys(NAME_PARTS) as $k) if ($err = name_error($k, $p[$k])) return "A new student needs a first name and surname. $err";
    if ($phone !== '' && !whatsapp($phone)) return 'Not a valid phone number.';
    $id = create_account('student', $p, $email, mb_substr($phone, 0, 30), mb_substr($reg, 0, 60));
    if (!$id) return 'This email was added a moment ago. Try again.';
    if ($err = enrol($training['id'], $id, 'approved')) {
        q('DELETE FROM users WHERE id = ?', [$id]); // do not leave an unused account behind
        return $err;
    }
    send_code($id, $training['title']);
    return null;
}
// Reads the uploaded CSV file. Returns rows of [name parts, email, phone, registration number], or an error message.
// Columns: first name, middle name, surname, email, phone, registration number.
// Older files with a single full-name column (name, email, phone, registration number) still work.
function read_class_list(): array|string
{
    $f = $_FILES['list'] ?? null;
    if (!$f || !is_string($f['tmp_name']) || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) return 'Choose a CSV file.';
    $tooMany = 'Upload at most ' . MAX_IMPORT . ' students at a time.';
    if ($f['size'] > 200000) return $tooMany;
    $text = preg_replace('/^\xEF\xBB\xBF/', '', (string)file_get_contents($f['tmp_name']));
    if (str_contains($text, "\0")) return 'That is not a CSV file. In Excel, choose Save As and then CSV.';
    if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252'); // older Excel
    $lines = array_values(array_filter(preg_split('/\r\n|\r|\n/', $text), fn($l) => trim($l, " \t,;") !== ''));
    $separator = substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',';
    $list = array_map(fn($l) => array_map('trim', str_getcsv($l, $separator, '"', '')), $lines);
    if ($list && !array_filter($list[0], fn($c) => str_contains($c, '@'))) array_shift($list); // column titles
    if (!$list) return 'That file has no students in it.';
    if (count($list) > MAX_IMPORT) return $tooMany;
    return array_map(function (array $c) {
        if (str_contains($c[1] ?? '', '@')) { // the older layout, with the whole name in one column
            $c = array_pad($c, 4, '');
            return [split_name($c[0]), $c[1], $c[2], $c[3]];
        }
        $c = array_pad($c, 6, '');
        return [['first_name' => $c[0], 'middle_name' => $c[1], 'last_name' => $c[2]], $c[3], $c[4], $c[5]];
    }, $list);
}
// Handles both forms drawn by admit_forms(). Returns true when one of them was submitted.
function handle_admit(array $training): bool
{
    if (post('action') === 'admit') {
        $email = strtolower(post('email'));
        $p = [];
        foreach (array_keys(NAME_PARTS) as $k) $p[$k] = post($k, 200);
        $err = admit($training, $p, $email, post('phone', 30), post('reg_number', 60));
        if (!$err) audit("added $email to {$training['title']}");
        flash($err ?? 'The student is enrolled. New students sign in with a one-time code.', $err ? 'error' : 'ok');
        return true;
    }
    if (post('action') !== 'import') return false;
    $list = read_class_list();
    if (is_string($list)) {
        flash($list, 'error');
        return true;
    }
    set_time_limit(600); // emailing a whole class takes a while
    $added = 0;
    $problems = [];
    foreach ($list as [$p, $email, $phone, $reg]) {
        $err = admit($training, $p, $email, $phone, $reg);
        if ($err) $problems[] = ($email ?: full_name($p)) . ': ' . $err;
        else $added++;
    }
    if ($added) audit('added ' . plural($added, 'student') . " to {$training['title']} from a file");
    flash(plural($added, 'student') . ' enrolled.' . ($added ? ' New students sign in with a one-time code.' : ''), $added ? 'ok' : 'error');
    if ($problems) flash(plural(count($problems), 'row') . ' skipped. ' . implode(' ', array_slice($problems, 0, 15)) . (count($problems) > 15 ? ' And more.' : ''), 'error');
    return true;
}
function admit_forms(): void
{ ?>
  <details>
    <summary>Add a student by email</summary>
    <p>A new student is emailed a one-time code to sign in with. Someone who already has an account is enrolled straight away.</p>
    <form method="post" class="add-row">
      <?= csrf_field() ?><input type="hidden" name="action" value="admit">
      <?php
      foreach (NAME_PARTS as $k => $label) field($k, $k === 'middle_name' ? "$label (optional)" : $label, '', 'text', ($k === 'middle_name' ? '' : 'required ') . 'maxlength="' . NAME_MAX . '"');
      field('email', 'Email', '', 'email', 'required');
      field('phone', 'Phone (optional)', '', 'tel', 'maxlength="30"');
      field('reg_number', 'Registration number (optional)', '', 'text', 'maxlength="60"');
      ?>
      <button class="btn btn-small">Enrol student</button>
    </form>
  </details>
  <details>
    <summary>Upload a class list</summary>
    <p>Use a CSV file with these columns in order: first name, middle name, surname, email, phone, registration number.
      Middle name, phone and registration number can be empty. Spell names as on each student's ID: certificates are printed from them.</p>
    <form method="post" enctype="multipart/form-data" class="add-row">
      <?= csrf_field() ?><input type="hidden" name="action" value="import">
      <label>CSV file<input type="file" name="list" accept=".csv,text/csv" required></label>
      <button class="btn btn-small">Enrol everyone in the file</button>
    </form>
  </details>
<?php }

// ---------- Attendance ----------

function class_list(array $session): array
{
    // The class list comes from the training, or from seat bookings for a single session.
    $from = $session['training_id']
        ? ["enrolments x ON x.student_id = u.id AND x.status = 'approved' AND x.training_id = ?", $session['training_id']]
        : ['session_bookings x ON x.student_id = u.id AND x.session_id = ?', $session['id']];
    return rows("SELECT u.id, u.name, u.email, u.phone, a.present FROM users u JOIN {$from[0]} LEFT JOIN attendance a ON a.student_id = u.id AND a.session_id = ? ORDER BY u.name", [$from[1], $session['id']]);
}
function save_attendance(array $session, array $students): void
{
    $present = array_map('intval', array_filter((array)($_POST['present'] ?? []), 'is_string'));
    transaction(function () use ($students, $present, $session) {
        foreach ($students as $st) q('REPLACE INTO attendance (session_id, student_id, present) VALUES (?, ?, ?)', [$session['id'], $st['id'], (int)in_array($st['id'], $present, true)]);
    });
    audit("marked attendance for {$session['title']}");
    flash('Attendance saved.');
}
function attendance_form(array $students, bool $contacts = true): void
{
    if (!$students) {
        echo '<p class="empty">No students yet.</p>';
        return;
    } ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="attendance">
      <p>Tick everyone who came, then save.</p>
      <ul class="plain-list register">
        <?php foreach ($students as $st): ?>
          <li><label class="check"><input type="checkbox" name="present[]" value="<?= $st['id'] ?>"<?= $st['present'] ? ' checked' : '' ?>> <span><?= e($st['name']) ?><?php if ($contacts): ?><small><?= e($st['phone'] ?: $st['email']) ?></small><?php endif ?></span></label></li>
        <?php endforeach ?>
      </ul>
      <button class="btn">Save attendance</button>
    </form>
<?php }
