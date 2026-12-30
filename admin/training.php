<?php
// One training: its students and its classes.
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/layout.php';
require __DIR__ . '/../includes/people.php';
require __DIR__ . '/../includes/courses.php';
require_admin();

$id = query_id();
$t = row('SELECT * FROM trainings WHERE id = ?', [$id]) ?? not_found();

if (is_post()) {
    if (handle_admit($t)) redirect("admin/training.php?id=$id");
    $pid = post_int('person_id') ?? 0;
    $person = row('SELECT * FROM users WHERE id = ?', [$pid]);
    $name = $person['name'] ?? '';
    switch (post('action')) {
        case 'approve':
            if (q("UPDATE enrolments SET status = 'approved' WHERE training_id = ? AND student_id = ?", [$id, $pid])->rowCount()) {
                audit("approved $name for {$t['title']}");
                flash("$name is enrolled.");
            }
            break;
        case 'remove':
            if (q('DELETE FROM enrolments WHERE training_id = ? AND student_id = ?', [$id, $pid])->rowCount()) {
                audit("removed $name from {$t['title']}");
                flash("$name is removed from this training.");
            }
            break;
        case 'add':
            $err = is_learner($person) ? enrol($id, $pid, 'approved') : 'Choose a student.';
            if (!$err) audit("added $name to {$t['title']}");
            flash($err ?? "$name is enrolled.", $err ? 'error' : 'ok');
            break;
        case 'assign':
            if (!$person || !in_array($person['role'], TEACHING_ROLES, true)) break;
            q('INSERT IGNORE INTO training_staff (training_id, user_id) VALUES (?, ?)', [$id, $pid]);
            audit("assigned $name to {$t['title']}");
            flash("$name is assigned to this training.");
            break;
        case 'unassign':
            if (q('DELETE FROM training_staff WHERE training_id = ? AND user_id = ?', [$id, $pid])->rowCount()) {
                audit("took $name off {$t['title']}");
                flash("$name is no longer assigned to this training.");
            }
            break;
        case 'delete':
            delete_lesson_files('m.training_id', $id);
            q('DELETE FROM trainings WHERE id = ?', [$id]);
            audit("deleted the training {$t['title']}");
            flash('Training deleted.');
            redirect('admin/trainings.php');
    }
    redirect("admin/training.php?id=$id");
}

$students = rows('SELECT u.*, e.status AS enrolment FROM enrolments e JOIN users u ON u.id = e.student_id WHERE e.training_id = ? ORDER BY e.status, u.name', [$id]);
$others = ['' => 'Choose a student'] + array_column(rows("SELECT id, CONCAT(name, ' (', email, ')') AS label FROM users
    WHERE role IN ('student','class_rep') AND status = 'active' AND id NOT IN (SELECT student_id FROM enrolments WHERE training_id = ?) ORDER BY name", [$id]), 'label', 'id');
[$lessonCount, $progress] = class_progress($id);
$staff = rows('SELECT u.* FROM training_staff s JOIN users u ON u.id = s.user_id WHERE s.training_id = ? ORDER BY u.role, u.name', [$id]);
$free = ['' => 'Choose a person'];
foreach (rows("SELECT id, name, role FROM users WHERE role IN ('instructor','trainer','mentor') AND status = 'active'
    AND id NOT IN (SELECT user_id FROM training_staff WHERE training_id = ?) ORDER BY role, name", [$id]) as $p) $free[$p['id']] = "{$p['name']} (" . ROLES[$p['role']][0] . ')';
$classes = rows('SELECT s.*, (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id AND a.present = 1) AS present,
    (SELECT COUNT(*) FROM attendance a WHERE a.session_id = s.id) AS marked FROM class_sessions s WHERE s.training_id = ? ORDER BY s.starts_at', [$id]);

app_header($t['title'], 'admin/trainings.php'); ?>
<p><a class="link" href="<?= url('admin/trainings.php') ?>">All trainings</a></p>
<div class="page-head">
  <div><h1><?= e($t['title']) ?></h1><p><?= tag($t['status']) ?> <?= e(date_range($t)) ?></p></div>
  <div class="button-row">
    <a class="btn btn-outline" href="<?= url("training.php?id=$id") ?>">View public page</a>
    <a class="btn btn-outline" href="<?= url("team/training.php?id=$id") ?>">Assignments and notices</a>
    <a class="btn btn-outline" href="<?= url("admin/content.php?id=$id") ?>">Course content<?= $lessonCount ? " ($lessonCount)" : '' ?></a>
    <a class="btn" href="<?= url("admin/training_form.php?id=$id") ?>">Edit training</a>
  </div>
</div>

<section class="panel">
  <div class="page-head"><h2>Classes</h2><a class="btn btn-small" href="<?= url("admin/session_form.php?training=$id") ?>">Add class sessions</a></div>
  <?php if (!$classes): ?><p class="empty">No classes yet. You can add one, or a whole weekly timetable at once.</p><?php else: ?>
  <div class="table-wrap tall"><table>
    <thead><tr><th>When</th><th>Class</th><th>Attendance</th><th>Status</th></tr></thead>
    <tbody><?php foreach ($classes as $c): ?>
      <tr>
        <td><?= e(when($c['starts_at'])) ?></td>
        <td><a class="link" href="<?= url('admin/session.php?id=' . $c['id']) ?>"><?= e($c['title']) ?></a><small><?= e($c['code']) ?></small></td>
        <td><?= $c['marked'] ? $c['present'] . ' of ' . $c['marked'] : 'Not marked' ?></td>
        <td><?= tag($c['status']) ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
</section>

<section class="panel">
  <h2>Instructors, trainers and mentors</h2>
  <?php if (!$staff): ?><p class="empty">Nobody is assigned yet. <a class="link" href="<?= url('admin/team.php') ?>">Add people on the Team and roles page</a>.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Name</th><th>Role</th><th></th></tr></thead>
    <tbody><?php foreach ($staff as $p): ?>
      <tr>
        <td><?= e($p['name']) ?><small><?= e($p['email']) ?></small></td>
        <td><?= e(ROLES[$p['role']][0]) ?></td>
        <td class="actions"><?php action_button('Remove', 'unassign', ['person_id' => $p['id']], "Take {$p['name']} off this training?", 'btn-plain danger') ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
  <?php if (count($free) > 1): ?>
  <form method="post" class="add-row">
    <?= csrf_field() ?><input type="hidden" name="action" value="assign">
    <?php choose('person_id', 'Assign a person', $free) ?>
    <button class="btn btn-small">Assign</button>
  </form>
  <?php endif ?>
</section>

<section class="panel">
  <h2>Students</h2>
  <?php if (!$students): ?><p class="empty">No students yet.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th>Student</th><th>Phone</th><?php if ($lessonCount): ?><th>Course progress</th><?php endif ?><th>Enrolment</th><th></th></tr></thead>
    <tbody><?php foreach ($students as $s): ?>
      <tr>
        <td><a class="link" href="<?= url('admin/student.php?id=' . $s['id']) ?>"><?= e($s['name']) ?></a><small><?= e($s['email']) ?></small><?php if ($s['role'] === 'class_rep'): ?><small>Class representative</small><?php endif ?></td>
        <td><?= e($s['phone']) ?></td>
        <?php if ($lessonCount): $p = $progress[$s['id']] ?? ['done' => 0, 'percent' => 0, 'last_at' => null]; ?>
        <td><?= progress_line($p['percent'], $p['percent'] . '%, ' . $p['done'] . ' of ' . $lessonCount) ?><?php if ($p['last_at']): ?><small>Last active <?= e(day($p['last_at'])) ?></small><?php endif ?></td>
        <?php endif ?>
        <td><?= tag($s['enrolment']) ?></td>
        <td class="actions">
          <?php if ($s['enrolment'] === 'pending') action_button('Approve', 'approve', ['person_id' => $s['id']]) ?>
          <?php action_button('Remove', 'remove', ['person_id' => $s['id']], "Remove {$s['name']} from this training?", 'btn-plain danger') ?>
        </td>
      </tr>
    <?php endforeach ?></tbody>
  </table></div>
  <?php endif ?>
  <?php if (count($others) > 1): ?>
  <form method="post" class="add-row">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <?php choose('person_id', 'Add a student', $others) ?>
    <button class="btn btn-small">Add</button>
  </form>
  <?php endif ?>
  <?php admit_forms() ?>
</section>
<?php action_button('Delete this training', 'delete', [], 'Delete this training with all its classes, enrolments and attendance? This cannot be undone.', 'btn-plain danger');
app_footer();
