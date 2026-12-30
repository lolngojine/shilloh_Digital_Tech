<?php
// Create an account with any role, and manage everyone who is not a student.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/people.php';
require __DIR__ . '/../includes/photos.php';
$u = require_admin();
$roles = roles_given_by($u);
$errors = [];

if (is_post()) {
    $action = post('action');
    if ($action === 'invite') {
        $p = posted_name($errors);
        $name = $p['name'];
        $email = strtolower(post('email'));
        $role = post('role');
        $training = post('training_id') === '' ? null : row('SELECT * FROM trainings WHERE id = ?', [post_int('training_id') ?? 0]);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
        if (post('phone') !== '' && !whatsapp(post('phone'))) $errors['phone'] = 'Enter a valid phone number, for example 0712345678.';
        if (!isset($roles[$role])) $errors['role'] = 'Choose a role from the list.';
        if (!$errors) {
            $id = create_account($role, $p, $email, post('phone', 30));
            if (!$id) $errors['email'] = 'That email already has an account.';
            else {
                audit("created $email as $role");
                flash("$name is added.");
                $joined = '';
                if ($training && in_array($role, TEACHING_ROLES, true)) {
                    q('INSERT INTO training_staff (training_id, user_id) VALUES (?, ?)', [$training['id'], $id]);
                    $joined = $training['title'];
                } elseif ($training && is_learner(['role' => $role])) {
                    if ($err = enrol($training['id'], $id, 'approved')) flash("Not added to the training. $err", 'error');
                    else $joined = $training['title'];
                }
                send_code_and_say_so($id, $joined);
                redirect('admin/team.php');
            }
        }
    } else {
        $a = row('SELECT * FROM users WHERE id = ?', [post_int('id') ?? 0]) ?? not_found();
        // Everyone manages their own photo on My account
        if (!can_manage($u, $a)) not_found();
        if (handle_photo($a, "{$a['name']}'s")) redirect('admin/team.php');
        switch ($action) {
            case 'code':
                if ($a['status'] !== 'active') break;
                send_code_and_say_so($a['id']);
                audit("sent a one-time code to {$a['email']}");
                break;
            case 'role':
                $role = post('role');
                if (isset($roles[$role]) && $role !== $a['role']) change_role($a, $role);
                break;
            case 'status':
                $status = $a['status'] === 'active' ? 'suspended' : 'active';
                q('UPDATE users SET status = ? WHERE id = ?', [$status, $a['id']]);
                audit("set {$a['email']} to $status");
                flash("{$a['name']} is now $status.");
                break;
            case 'delete':
                if (is_learner($a)) not_found(); // students are deleted from their own page
                q('DELETE FROM users WHERE id = ?', [$a['id']]);
                delete_photo_file($a['photo']);
                audit("removed {$a['email']} ({$a['role']})");
                flash("{$a['name']} is removed.");
                break;
        }
        redirect('admin/team.php');
    }
}

$team = rows("SELECT u.*, (SELECT GROUP_CONCAT(t.title ORDER BY t.title SEPARATOR ', ') FROM training_staff s JOIN trainings t ON t.id = s.training_id WHERE s.user_id = u.id) AS trainings
  FROM users u WHERE u.role NOT IN ('student','class_rep') ORDER BY u.role, u.name");
$trainings = ['' => 'None for now'] + array_column(rows("SELECT id, title FROM trainings WHERE status <> 'closed' ORDER BY title"), 'title', 'id');
app_header('Team and roles', 'admin/team.php'); ?>
<h1>Team and roles</h1>
<?php errors_box($errors);
field_errors([]); // the role menus in the table are separate forms ?>
<section class="panel">
  <div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Role</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead>
    <tbody><?php foreach ($team as $a): $name = $a['name']; ?>
      <tr>
        <td><div class="person"><?= avatar($a) ?><div><?= e($name) ?><small><?= e($a['email']) ?></small></div></div></td>
        <td><?= e(ROLES[$a['role']][0]) ?><?php if ($a['trainings']): ?><small><?= e($a['trainings']) ?></small><?php endif ?></td>
        <td><?= tag($a['password_hash'] || $a['status'] === 'suspended' ? $a['status'] : 'invited') ?></td>
        <td><?= $a['last_login_at'] ? e(when($a['last_login_at'])) : 'Never' ?></td>
        <td class="actions"><?php if ($a['id'] === $u['id']): ?><a class="link" href="<?= url('account.php') ?>">You: edit on My account</a><?php elseif (can_manage($u, $a)):
          role_form($a, $roles);
          photo_form($a, ['id' => $a['id']], compact: true);
          if ($a['status'] === 'active') action_button($a['password_hash'] ? 'Reset password' : 'Send new code', 'code', ['id' => $a['id']]);
          action_button($a['status'] === 'active' ? 'Suspend' : 'Reactivate', 'status', ['id' => $a['id']], $a['status'] === 'active' ? "Suspend $name? They will be signed out." : '');
          action_button('Remove', 'delete', ['id' => $a['id']], "Remove $name and their account?", 'btn-plain danger');
        endif ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <p>Students and class representatives are on the <a class="link" href="<?= url('admin/students.php') ?>">Students</a> page.</p>
</section>
<form method="post" class="form-card">
  <h2>Add a person</h2>
  <p>They are emailed a one-time code. They sign in with it and then choose their own password.</p>
  <input type="hidden" name="action" value="invite">
  <?php
  echo csrf_field();
  field_errors($errors);
  name_fields($errors ? ($p ?? []) : [], 'Spelled as on their national ID or passport: certificates are printed from it.');
  row_start('Contact');
  field('email', 'Email', $errors ? post('email') : '', 'email', 'required');
  field('phone', 'Phone (optional)', $errors ? post('phone') : '', 'tel', 'maxlength="30"');
  row_end();
  row_start('Role');
  choose('role', 'Role', $roles, post('role') ?: 'student');
  choose('training_id', 'Add to a training', $trainings, post('training_id'));
  row_end();
  ?>
  <small>The training is not used for owners, admins and investors.</small>
  <button class="btn">Add and send code</button>
</form>
<?php app_footer();
