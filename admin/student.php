<?php
// Add a student, or view and edit one when ?id= is given.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/people.php';
require __DIR__ . '/../includes/photos.php';
$u = require_admin();
$roles = roles_given_by($u);

$id = query_id();
// The role check matters: without it any admin could edit an owner through this page.
$s = $id ? (row("SELECT * FROM users WHERE id = ? AND role IN ('student','class_rep')", [$id]) ?? not_found())
    : ['name' => '', 'first_name' => '', 'middle_name' => '', 'last_name' => '', 'email' => '', 'phone' => '', 'institution' => '', 'course' => '', 'reg_number' => '', 'id_number' => ''];
$name = $s['name'];
$errors = [];

if (is_post()) {
    $action = post('action');
    if ($id && $action !== 'save') {
        if (handle_photo($s, "$name's")) redirect("admin/student.php?id=$id");
        switch ($action) {
            case 'code':
                if ($s['status'] !== 'active') break;
                send_code_and_say_so($id);
                audit("sent a one-time code to {$s['email']}");
                break;
            case 'role':
                $role = post('role');
                if (!isset($roles[$role]) || $role === $s['role']) break;
                change_role($s, $role);
                if (!is_learner(['role' => $role])) redirect('admin/team.php');
                break;
            case 'status':
                $new = $s['status'] === 'active' ? 'suspended' : 'active';
                q('UPDATE users SET status = ? WHERE id = ?', [$new, $id]);
                audit("set {$s['email']} to $new");
                flash("$name is now $new.");
                break;
            case 'delete':
                q('DELETE FROM users WHERE id = ?', [$id]);
                delete_photo_file($s['photo']);
                audit("deleted the student {$s['email']}");
                flash('Student deleted.');
                redirect('admin/students.php');
        }
        redirect("admin/student.php?id=$id");
    }
    $d = posted_name($errors) + ['email' => strtolower(post('email')), 'phone' => post('phone', 30),
        'institution' => post('institution', 120), 'course' => post('course', 120), 'reg_number' => post('reg_number', 60), 'id_number' => post('id_number', 40)];
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if ($d['phone'] !== '' && !whatsapp($d['phone'])) $errors['phone'] = 'Enter a valid phone number, for example 0712345678.';
    if (!$errors) {
        // Keys come from this page, never from the form. Empty optional fields are stored as NULL.
        $values = array_map(fn($k, $v) => $v === '' && !in_array($k, ['first_name', 'last_name'], true) ? null : $v, array_keys($d), array_values($d));
        try {
            if ($id) {
                q('UPDATE users SET ' . implode(' = ?, ', array_keys($d)) . ' = ? WHERE id = ?', [...$values, $id]);
                if ($d['email'] !== $s['email']) q('DELETE FROM login_codes WHERE user_id = ?', [$id]); // it went to the old address
                q('UPDATE users SET verified_phone = NULL WHERE id = ? AND NOT (verified_phone <=> ?)', [$id, normal_phone($d['phone'])]); // a new number is not confirmed
                audit("updated the student {$d['email']}");
                flash('Student saved.');
                redirect("admin/student.php?id=$id");
            }
            q('INSERT INTO users (' . implode(', ', array_keys($d)) . ') VALUES (' . implode(', ', array_fill(0, count($d), '?')) . ')', $values);
            $new = (int)db()->lastInsertId();
            flash('Student added.');
            send_code_and_say_so($new);
            audit("added the student {$d['email']}");
            redirect("admin/student.php?id=$new");
        } catch (PDOException $ex) {
            if (!is_duplicate($ex)) throw $ex;
            $errors['email'] = 'That email already has an account.';
        }
    }
    $s = array_merge($s, $d);
}

app_header($id ? $name : 'Add a student', 'admin/students.php'); ?>
<p><a class="link" href="<?= url('admin/students.php') ?>">All students</a></p>
<h1 class="with-avatar"><?php if ($id) echo avatar($s, 'avatar-md') ?><?= $id ? e($name) : 'Add a student' ?></h1>
<?php errors_box($errors) ?>
<div class="two-col">
  <form method="post" class="form-card<?= $id ? "" : " span-all" ?>">
    <h2>Details</h2>
    <input type="hidden" name="action" value="save">
    <?php
    echo csrf_field();
    name_fields($s, 'Spelled as on their national ID or passport: certificates are printed from it.');
    row_start('Contact');
    field('email', 'Email', $s['email'], 'email', 'required');
    field('phone', 'Phone', $s['phone'], 'tel', 'maxlength="30"');
    row_end();
    row_start('Studies (optional)');
    field('institution', 'School or employer', $s['institution'], 'text', 'maxlength="120"');
    field('course', 'Course of study', $s['course'], 'text', 'maxlength="120"');
    field('reg_number', 'Registration number', $s['reg_number'], 'text', 'maxlength="60"');
    field('id_number', 'National ID or passport number', $s['id_number'], 'text', 'maxlength="40"');
    row_end();
    ?>
    <button class="btn"><?= $id ? 'Save details' : 'Add student' ?></button>
  </form>
  <?php if ($id):
    $trainings = rows('SELECT t.id, t.title, e.status, COUNT(a.session_id) AS marked, COALESCE(SUM(a.present), 0) AS present
      FROM enrolments e JOIN trainings t ON t.id = e.training_id
      LEFT JOIN class_sessions c ON c.training_id = t.id
      LEFT JOIN attendance a ON a.session_id = c.id AND a.student_id = e.student_id
      WHERE e.student_id = ? GROUP BY t.id, t.title, e.status ORDER BY t.id DESC', [$id]);
    $appointments = rows('SELECT * FROM appointments WHERE student_id = ? ORDER BY starts_at DESC LIMIT 10', [$id]);
    $wa = whatsapp($s['phone']); ?>
  <div>
    <section class="panel">
      <h2>Profile photo</h2>
      <?php photo_form($s) ?>
    </section>
    <section class="panel">
      <h2>Trainings</h2>
      <?php if (!$trainings): ?><p class="empty">Not in any training.</p><?php endif ?>
      <ul class="plain-list"><?php foreach ($trainings as $t): ?>
        <li><a class="link" href="<?= url('admin/training.php?id=' . $t['id']) ?>"><?= e($t['title']) ?></a> <?= tag($t['status']) ?><?php if ($t['marked']): ?><small>Classes attended: <?= $t['present'] ?> of <?= $t['marked'] ?></small><?php endif ?></li>
      <?php endforeach ?></ul>
    </section>
    <section class="panel">
      <h2>Appointments</h2>
      <?php if (!$appointments): ?><p class="empty">None yet.</p><?php endif ?>
      <ul class="plain-list"><?php foreach ($appointments as $a): ?>
        <li><a class="link" href="<?= url('admin/appointment.php?id=' . $a['id']) ?>"><?= e(when($a['starts_at'])) ?></a> <?= tag($a['status']) ?><small><?= e($a['topic']) ?></small></li>
      <?php endforeach ?></ul>
    </section>
    <section class="panel">
      <h2>Account</h2>
      <p><?= tag($s['password_hash'] || $s['status'] === 'suspended' ? $s['status'] : 'invited') ?> <?= $s['last_login_at'] ? 'Last signed in ' . e(when($s['last_login_at'])) : 'Has not signed in yet' ?></p>
      <?php role_form($s, $roles) ?>
      <div class="button-row">
        <?php if ($wa): ?><a class="btn-plain" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer">WhatsApp</a><?php endif;
        if ($s['status'] === 'active') action_button($s['password_hash'] ? 'Reset password' : 'Send new code', 'code');
        action_button($s['status'] === 'active' ? 'Suspend' : 'Reactivate', 'status', [], $s['status'] === 'active' ? "Suspend $name? They will be signed out." : '');
        action_button('Delete', 'delete', [], "Delete $name with all their bookings and attendance? This cannot be undone.", 'btn-plain danger') ?>
      </div>
    </section>
  </div>
  <?php endif ?>
</div>
<?php app_footer();
